# Tasks

## 1. Sign-in helper and cookies plumbing

- [x] 1.1 Add the Python CDP sign-in helper (`bin/youtube-login.py`): launch
      Chromium with the configured proxy and a normal user agent, submit the
      account credentials, track status/challenge/verification-code input, and
      save Netscape cookies atomically on success only.
- [x] 1.2 Add the YouTube auth service/interface: configuration check, status
      reading with stale-PID handling, detached sign-in start, verification
      code handoff, and cookie presence detection.
- [x] 1.3 Add `--cookies /application/var/youtube-cookies.txt` to the production
      yt-dlp configuration and document the env keys in `docker/.env.example`.
- [x] 1.4 Add deploy credential rendering: map the GitHub secrets in the deploy
      workflow and upsert them into `docker/.env` with a host script.

## 2. Admin YouTube page

- [x] 2.1 Add the admin YouTube controller and routes: status page, CSRF-checked
      start action, verification code action, audit action enum case, flashes
      and en/ru labels.
- [x] 2.2 Add the YouTube menu item and template: configured/cookies state,
      progress with auto-refresh while pending, challenge number, code form,
      and sign-in button.
- [x] 2.3 Add service unit tests (configured check, status/stale state, code
      handoff, missing/failed cookies) and controller functional tests (access,
      page render, start with/without CSRF, challenge display).

## 3. Integration checks

- [ ] 3.1 Full test suite passes (`make test`).
- [ ] 3.2 Lint passes (`make lint`: php-cs-fixer, PHPStan 6, Psalm 4, peck).
- [x] 3.3 OpenSpec validation passes (`make openspec-validate`).
- [ ] 3.4 Verify the sign-in flow against YouTube on the VPS and confirm a
      YouTube link downloads through the bot.

## Workflow follow-up

- Commit, push, open a PR, merge it, and cut the release tag.
- Archive the change (`/opsx:archive`) after the release.
- Update the task journal in `$TASKS_DIR/ytdownloader/` (pull --rebase first,
  commit and push).
