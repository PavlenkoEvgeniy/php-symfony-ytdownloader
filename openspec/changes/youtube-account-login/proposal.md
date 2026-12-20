# Proposal

## Why

YouTube again rejects the production downloads with "Sign in to confirm you're
not a bot". yt-dlp does not support YouTube password login, so the service
needs cookies from a signed-in account. The operator suggested signing in from
the Admin Panel because the account has two-factor verification: the server
starts the sign-in with the account credentials, shows the verification
challenge in the Admin Panel, and the operator completes it on their phone.
There is no GitHub issue for this change.

## What Changes

- The Admin Panel gets a YouTube page that starts a sign-in to the configured
  YouTube account, shows the progress, displays the verification number to
  match on the trusted phone, and accepts a verification code when Google asks
  for one.
- A successful sign-in saves the account cookies on the VPS; the Telegram link
  probe, size estimate and download pass those cookies to yt-dlp.
- Account credentials come from GitHub secrets and are written into the
  untracked deployment env file by the deploy workflow.

## Capabilities

### New Capabilities

- `youtube-auth`: signing in to the YouTube account from the Admin Panel and
  using the stored account cookies for downloads.

### Modified Capabilities

(none)

## Impact

- Code: admin YouTube controller and template, a sign-in service that runs a
  headless Chromium helper script, an audit action, en/ru translations, the
  production yt-dlp configuration, deploy workflow credential rendering, tests.
- Operations: GitHub secrets `YTDLP_USERNAME` and `YTDLP_PASSWORD`; the
  password is passed to the php-fpm container through the untracked
  `docker/.env` alongside the existing proxy secrets. Account cookies live in
  the project `var/` directory and survive deploys and container restarts.
- Out of scope: automatic re-login when cookies expire (the operator signs in
  again from the Admin Panel), signing in with multiple YouTube accounts,
  OAuth or YouTube API access, and changes to the user-facing download flow.
