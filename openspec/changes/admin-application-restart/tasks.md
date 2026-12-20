# Tasks

## 1. Restart service

- [ ] 1.1 Add the application restart service and its interface: signal
      Messenger Workers through the restart cache pool, reload php-fpm with
      USR2, restart the Telegram poller through supervisorctl, collect failed
      steps, and record the audit action enum case.
- [ ] 1.2 Add a unit test with a fake supervisorctl executable and an array
      cache pool verifying the successful sequence, the worker restart signal,
      and failure reporting when a supervisor command or the cache fails.

## 2. Admin action and page control

- [ ] 2.1 Add the POST action to the admin dashboard controller: CSRF check,
      invoke the restart service, audit success/failure with failed steps,
      flash the outcome, redirect to Active Tasks; register the service alias.
- [ ] 2.2 Add the confirmation-guarded Restart Application button to the
      Active Tasks template with en/ru labels, title and confirmation text.
- [ ] 2.3 Add functional tests that the action is offered, a confirmed restart
      flashes success and audits, an invalid CSRF token rejects the request
      and audits the attempt, and a failed restart flashes an error.

## 3. Runtime configuration and decision doc

- [ ] 3.1 Make the supervisor control socket group-writable by `www-data` in
      the container supervisor configuration.
- [ ] 3.2 Record the restart mechanism and socket trade-off in an ADR and link
      it from the design.

## 4. Integration checks

- [ ] 4.1 Full test suite passes (`make test`).
- [ ] 4.2 Lint passes (`make lint`: php-cs-fixer, PHPStan 6, Psalm 4, peck).
- [ ] 4.3 OpenSpec validation passes (`make openspec-validate`).

## Workflow follow-up

- Commit, push, open a PR, merge it, and cut the release tag.
- Archive the change (`/opsx:archive`) after the release.
- Update the task journal in `$TASKS_DIR/ytdownloader/` (pull --rebase first,
  commit and push).
