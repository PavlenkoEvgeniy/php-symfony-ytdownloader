# Spec Delta

## ADDED Requirements

### Requirement: Restarting the application from Active Tasks

The Admin Panel SHALL offer an action on the Active Tasks page that reloads
the web application and restarts the background Workers and the Telegram
poller. The action SHALL ask for confirmation, SHALL reject requests without a
valid CSRF token, and SHALL report success or failure in the admin flash and
in the audit trail.

#### Scenario: Restart action is offered

- **WHEN** an administrator opens the Active Tasks page
- **THEN** the page offers a Restart Application action

#### Scenario: Confirmation is asked first

- **WHEN** an administrator triggers the restart action
- **THEN** the browser asks for confirmation before the request is sent
- **AND** cancelling the confirmation sends no restart request

#### Scenario: Confirmed restart succeeds

- **WHEN** an administrator confirms the restart with a valid CSRF token
- **THEN** the web application is reloaded
- **AND** the background Workers and the Telegram poller are restarted
- **AND** the admin flash reports that the restart was requested
- **AND** the audit trail records a successful restart

#### Scenario: Request without a valid CSRF token is rejected

- **WHEN** a restart request carries no valid CSRF token
- **THEN** the application is not restarted
- **AND** the admin flash reports an invalid CSRF token
- **AND** the audit trail records a failed attempt

#### Scenario: Restart failure is reported

- **WHEN** a confirmed restart cannot complete one of its steps
- **THEN** the admin flash reports that the restart failed
- **AND** the audit trail records an unsuccessful restart

### Requirement: In-progress download survives application restart

When the application is restarted, a Download Task already being processed
SHALL NOT be aborted: its Worker SHALL finish the current message before
exiting, and a new Worker SHALL start afterwards.

#### Scenario: Active download finishes during restart

- **WHEN** a Worker is processing a Download Task and an administrator restarts the application
- **THEN** the current download is allowed to finish
- **AND** a new Worker starts afterwards to process subsequent tasks
