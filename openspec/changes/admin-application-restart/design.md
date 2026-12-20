# Design

## Context

The php-fpm container runs `supervisord` as PID 1 with php-fpm, two
`messenger-consume` Workers, the Telegram poller and pruning loops as supervised
programs (ADR-0003). The Admin Panel Active Tasks page already hosts operational
POST actions that follow one pattern: CSRF check, audit event, flash, redirect
back (purge queue, reset stuck, clear errors, prune orphans). The operator
currently restarts the application over SSH with `make restart`, which restarts
the whole stack.

## Goals / Non-Goals

**Goals:**

- One confirmed action on Active Tasks that reloads the web application,
  restarts the Workers and the Telegram poller without SSH.
- Do not interrupt an in-progress Download Task.
- Report success or failure to the administrator and the audit trail.

**Non-Goals:**

- Restarting containers, PostgreSQL, Redis, Caddy or Xray.
- Clearing the Symfony cache or deploying a new image.
- Re-running one-shot startup programs (queue reset, audit prune, Telegram
  command registration).
- Restarting the hourly pruning loops: each tick is a separate console
  process that already loads fresh application state.

## Decisions

- **Workers restart through the Messenger restart signal, not by killing
  processes.** `messenger:stop-workers` signals are read by
  `StopWorkerOnRestartSignalListener`: a Worker finishes the message it is
  handling, stops, and Supervisor's `autorestart` starts a replacement. This
  preserves the in-progress download guarantee and matches the queue recovery
  rules (ADR-0013). The restart service writes the same cache pool item that
  the console command writes.
- **php-fpm reloads with the graceful USR2 signal.** A full restart would kill
  the admin request itself; USR2 asks the PHP-FPM master to reload and replace
  its children gracefully, so the response completes and later requests use new
  workers.
- **Supervisor performs the remaining process operations.** The service runs
  `supervisorctl signal USR2 php-fpm` and `supervisorctl restart telegram-poll`
  through Symfony Process. To allow this without a root helper, the supervisor
  control socket becomes group-writable by `www-data` (`chown=root:www-data`,
  `chmod=0770`) — recorded in
  [ADR-0019](../../../docs/adr/0019-admin-restart-controls-supervisord.md).
  Supervisor can only control the processes configured in the container, not
  run arbitrary commands.
- **The service returns a result array like the existing services.** It
  reports which steps failed; the controller maps that to a success/error
  flash and an audit event with the failed step names, so a partial failure is
  visible in the audit trail and the UI.

## Risks / Trade-offs

- [The application runs as `www-data` and can control container processes] →
  the admin is already the only user with access to this page; code execution
  in the app could stop or restart supervised processes anyway, so the socket
  widens no data access. The alternative (Docker socket or a root helper)
  increases host-level risk much more.
- [Supervisor control fails if the container still runs the old supervisord
  configuration] → the socket permission is part of the image; deploying a
  release recreates the container with the new configuration.
- [A restart step fails while others succeed] → the service reports failure
  and the audit trail lists the failed steps; the administrator can retry.

## Migration Plan

Standard release; no database schema change, no data migration. The image
rebuild carries the new supervisor configuration. Rollback = previous tag.

## Open Questions

None.
