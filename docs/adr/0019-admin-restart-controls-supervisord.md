# Admin restart controls supervisord

The Admin Panel needs a Restart Application action so the operator can reload
the web application and restart the background processes without SSH. The
application runs as `www-data` inside the php-fpm container, where `supervisord`
is PID 1 and owns php-fpm, the Workers and the Telegram poller (ADR-0003).

## Decision

The Active Tasks page exposes a CSRF-protected, confirmed restart action. Its
service:

- signals Messenger Workers through the Messenger restart signal cache pool:
  each Worker finishes its current message, stops, and Supervisor `autorestart`
  starts a replacement, so an in-progress download is not aborted;
- sends `USR2` to php-fpm through `supervisorctl` for a graceful reload of the
  web application;
- restarts the `telegram-poll` program through `supervisorctl`.

The supervisor control socket is made readable by the runtime group
(`chown=root:www-data`, `chmod=0770`) so `www-data` can run `supervisorctl`.
Supervisor only controls the programs configured in the container; it does not
grant an arbitrary shell.

## Considered Options

- **Mount the Docker socket** — would allow restarting containers from the UI,
  but exposes the host Docker daemon to application code; rejected.
- **A root watcher polling a restart-request file** — avoids widening the
  Supervisor socket, but adds a long-running root process and file-based IPC
  for a single-box service; rejected as more moving parts.
- **Restarting the container itself** — not possible from inside without the
  Docker socket; the admin action deliberately restarts only application
  processes, not PostgreSQL, Redis, Caddy or Xray.
- **Killing Workers on restart** — a killed Worker never redelivers its
  message, leaving tasks `processing`; the Messenger restart signal avoids
  that failure mode.

## Consequences

- Application code running as `www-data` can stop or restart the supervised
  processes inside its own container. It gains no access to host resources or
  to data it could not already reach.
- The new supervisor socket configuration ships with the image; the container
  must be recreated by a deploy for the restart action to work.
- The action does not clear the Symfony cache or restart one-shot startup
  programs; a code release still goes through the normal deploy.
