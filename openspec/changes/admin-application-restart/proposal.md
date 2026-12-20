# Proposal

## Why

Restarting the application currently requires SSH access to the VPS and running
`make restart` or `make prod-restart`. That is the wrong tool for the operator
when the web application, a Worker or the Telegram poller needs a fresh start:
it takes the whole stack down and has already failed once when run with the
wrong compose files. The Admin Panel already offers operational controls for
the queue on the Active Tasks page; restarting the application belongs there.
There is no GitHub issue for this change.

## What Changes

- A new action on the admin Active Tasks page requests an application restart:
  the web application is reloaded, background Workers are restarted after
  finishing their current message, and the Telegram poller is restarted.
- A Download Task already being processed is not aborted: its Worker finishes
  the current message before exiting, and Supervisor starts a fresh Worker.
- The action asks for confirmation, requires a CSRF token, reports success or
  failure in the admin flash, and records the attempt in the audit trail.

## Capabilities

### New Capabilities

(none)

### Modified Capabilities

- `admin-panel`: new requirement for restarting the application from the
  Active Tasks page (confirmation, CSRF, graceful Worker restart, flash and
  audit reporting).

## Impact

- Code: admin dashboard controller (new POST action), application restart
  service, audit action enum, Active Tasks template, en/ru translations,
  supervisor configuration for the control socket, ADR recording the choice,
  unit and functional tests.
- Operations: the supervisor control socket becomes reachable by the runtime
  user inside the php-fpm container, so the application can reload PHP-FPM and
  restart the Telegram poller without a root helper or the Docker socket.
- Out of scope: restarting containers, PostgreSQL, Redis, Caddy or Xray;
  clearing the Symfony cache; changing the deployed image or code; starting
  one-shot startup programs again.
