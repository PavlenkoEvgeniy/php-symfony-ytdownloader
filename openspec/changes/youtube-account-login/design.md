# Design

## Context

Production yt-dlp traffic goes through the egress proxy (ADR-0018), but YouTube
still demands a signed-in session and rejects the automated sign-in with
"This browser or app may not be secure" unless a normal browser user agent is
used. The account also has two-factor verification: after the password Google
asks the phone to confirm a sign-in and match a number, or asks for a
verification code. yt-dlp supports YouTube only through cookies
(`--cookies`/`--cookies-from-browser`); password login is explicitly not
supported by its YouTube extractor.

The php-fpm image already contains Chromium and Python 3, and the container has
access to the egress proxy. The Admin Panel is the operator's surface for
operational actions and already has the audit/flash/CSRF pattern.

## Goals / Non-Goals

**Goals:**

- Start a real Chromium sign-in from the Admin Panel and show the 2FA challenge
  so the operator can approve it on the phone.
- Save Netscape-format cookies where yt-dlp can read them on every prod
  invocation, surviving deploys and container restarts.
- Keep credentials out of git and keep existing cookies on any failure.

**Non-Goals:**

- Automatic periodic re-login or cookie validity checks; the operator signs in
  again from the Admin Panel when YouTube rejects the session.
- Multiple accounts, OAuth/API access, or changes to the Telegram bot flow.
- Replacing the browser-cookie extraction already used by yt-dlp; the cookie
  file is merged alongside it and overrides matching cookie names.

## Decisions

- **Headless Chromium driven by a small Python CDP client.** The helper script
  ships in the repository (`bin/youtube-login.py`), uses only the Python
  standard library (WebSocket + Chrome DevTools Protocol), launches the
  container's Chromium with a normal Chrome user agent and basic password
  store, and writes status/cookies atomically. It runs detached from the admin
  request via `create_new_console`, so the request returns immediately and the
  page polls the status file.
- **Credentials from GitHub secrets through the untracked deploy env file.**
  The deploy workflow maps `YTDLP_USERNAME` and `YTDLP_PASSWORD` secrets to
  host env vars and `bin/render-youtube-credentials.sh` upserts them into
  `docker/.env` (already used for VLESS secrets). The php-fpm container gets
  them through `env_file`. No credential is written to git or logs.
- **Cookies in `/application/var/youtube-cookies.txt`.** The project directory
  is bind-mounted into the container and `var/` persists across deploys (only
  `var/cache` and `var/log` are purged). The production yt-dlp config adds
  `--cookies /application/var/youtube-cookies.txt`; missing files are ignored
  by yt-dlp's loader and recreated on save, and the existing
  `cookies-from-browser` jar is merged with the file jar (file values win).
- **Status and control files in `var/youtube-login/`.** `status.json` carries
  the state, message, challenge number and PID; `code.txt` carries a
  verification code from the admin form to the running helper. PHP treats a
  stale PID as an error state so a killed helper cannot leave the page stuck.
- **The helper runs as the web runtime user.** `www-data` can already run
  Chromium and write `var/`; there is no root process. The supervisor socket
  change from ADR-0019 is unrelated.

## Risks / Trade-offs

- [Google may change its sign-in DOM] → the helper uses stable selectors
  (`#identifierId`, `input[type=password]`, `#identifierNext`, `#passwordNext`)
  and reports an error status instead of crashing; the operator can retry from
  the page.
- [The account password is visible in the container environment] → the same
  threat model as the existing VLESS credentials in `docker/.env`; only root
  on the VPS and the container process can read it.
- [Cookies expire or rotate] → YouTube may reject them later; the page keeps
  the last successful state, downloads use the existing failure handling, and
  the operator signs in again.
- [A login helper is left running] → the helper has a five-minute timeout,
  PHP reports a stale PID as an error, and starting a new sign-in replaces the
  status; the previous helper's cookies are never written unless it succeeds.

## Migration Plan

Standard release; no database schema change. The deploy workflow must receive
the `YTDLP_USERNAME` and `YTDLP_PASSWORD` secrets; without them the page
reports that sign-in is unavailable and downloads keep working without
cookies. Rollback = previous tag.

## Open Questions

None.
