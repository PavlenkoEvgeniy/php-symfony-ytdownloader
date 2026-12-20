# 🎬 Video & Audio Downloader for YouTube, Instagram, Telegram, TikTok, and More

*A lightweight service for downloading video and audio from YouTube, Instagram, Telegram, TikTok, and more.*

**🛠 Tech Stack**:

- PHP 8.4 🐘
- Symfony 7 🎼
- EasyAdmin 4 🛠️
- Docker 🐳
- PostgreSQL 🐘
- Redis 🚀
- yt-dlp ⚡
- p3sdev/php-ytdlp-wrapper 📦
- botman/botman 🤖

## 📸 Preview

**📱 Mobile (light)**:

<img src="docs/preview/mobile-light-login.jpg" alt="Mobile login (light)" height="300"> <img src="docs/preview/mobile-light-downloads.jpg" alt="Mobile downloads (light)" height="300"> <img src="docs/preview/mobile-light-library.jpg" alt="Mobile library (light)" height="300"> <img src="docs/preview/mobile-light-profile.jpg" alt="Mobile profile (light)" height="300">

**📱 Mobile (dark)**:

<img src="docs/preview/mobile-login.jpg" alt="Mobile login" height="300"> <img src="docs/preview/mobile-downloads.jpg" alt="Mobile downloads" height="300"> <img src="docs/preview/mobile-library.jpg" alt="Mobile library" height="300"> <img src="docs/preview/mobile-profile.jpg" alt="Mobile profile" height="300">

## ⚠️ Legal Disclaimer

This program is strictly for lawful personal use. You must not use it to
download, distribute, or otherwise process copyrighted material without
explicit permission from the rights holder. Any use that violates YouTube's
terms of service, applicable laws, or third‑party rights is prohibited. By
using this program, you accept full responsibility for your actions and agree
that the authors and contributors are not liable for any misuse or resulting
violations.

## 📋 Tested with:

1. 🐧 Ubuntu 22.04
2. 🐳 Docker 28.5.2
3. 📦 Docker Compose v2.38.1
4. ⚙️ GNU Make 4.3

## 🚀 Quick Start

### ⚡ Run the Project

1. **Initialize new application**:
   ```bash
   make init
   ```
   Note: during initialization, all environment files (project and Docker) are generated automatically. If they are missing, run `make env-setup`.

2. **Restart application**:
   ```bash
   make restart
   ```

3. **Stop application**:
   ```bash
   make stop
   ```

4. **Set up the database (if needed)**:
   ```bash
   make db-setup
   ```

5. **Create an admin user from the console**:
   ```bash
   make docker-php
   php bin/console app:user-add <username> [password]
   ```

6. **Run tests**:
   ```bash
   make test
   ```
7. **Run tests with coverage**:
   ```bash
   make test-coverage
   ```

8. **List all available make commands**:
    ```bash
    make help
    ```

9. **Useful URLs**:
   - Health check: `GET http://host.tld/health`
   - Admin panel: `GET http://host.tld/admin`

### 🧰 Docker environment Xdebug defaults

Generated during `make init` (or `make env-setup`). The defaults below come from `docker/.env.example`:

- Xdebug: `XDEBUG_INSTALL=false`, `XDEBUG_MODE=off`, `XDEBUG_CLIENT_HOST=host.docker.internal`, `XDEBUG_CLIENT_PORT=9003`

### 🧪 Enable Xdebug (optional)

Set `XDEBUG_INSTALL=true` and `XDEBUG_MODE=debug` in your Docker env file (created from `docker/.env.example`), then restart the stack:

```bash
make build
make restart
```

## 🌐 Domain and HTTPS

Production terminates TLS in the `caddy` service from `docker/docker-compose.prod.yml`
(ADR-0007). Caddy obtains and renews a Let's Encrypt certificate for `APP_DOMAIN`
and proxies requests to the application nginx on the private Docker network; the
nginx port is not published in production (locally it stays on loopback).

- `APP_DOMAIN` comes from the `APP_DOMAIN` GitHub secret during deploy (or from
  `docker/.env` when running the prod compose file by hand).
- Ports **80** and **443** must be open on the VPS.
- `TELEGRAM_HOST_URL` must be `https://<APP_DOMAIN>`.
- Check: `curl -I https://<APP_DOMAIN>/health`.

Certificates and ACME account state persist in the `caddy-data` and `caddy-config`
volumes, so `make restart` does not reissue them.

## 🌍 Download egress

Production sends yt-dlp traffic through an Xray client that connects to a
VLESS + Reality endpoint and exposes `xray:1080` on the private Docker network
(ADR-0018). Downloading through the VPN keeps the service working when the VPS
address is rejected by the video platform.

- The `VLESS_*` values live in `docker/.env` (see `docker/.env.example`) and
  are connection secrets; they are not committed.
- `bin/render-xray-config.sh` (or `make xray-config`) renders
  `docker/xray.config.json`, which the `xray` service mounts. The deploy
  workflow runs it before the stack starts; run it again before a manual
  `make prod-restart`.
- For a manual production restart use `make prod-restart`: it includes the prod
  compose override and the prebuilt image tag of the checked-out commit. Plain
  `make restart` would stop the production-only services (Caddy, Xray, Telegram
  Bot API) and fail because Caddy already owns port 80.
- Check from the application container: `docker exec ytdownloader-php-fpm
  yt-dlp --print "%(id)s" <video-url>` prints the id when the proxy path works
  (the proxy comes from the mounted yt-dlp configuration).
- Local development and CI keep direct egress: the proxy exists only in
  `docker/docker-compose.prod.yml`.

## 🗂️ Library retention

The `library-prune` supervisor program runs `app:library:prune` hourly in the
php-fpm container. Files and their `Source` rows older than
`LIBRARY_RETENTION_DAYS` (1 by default) are deleted; the lifetime Total
Downloaded counter is not reduced. Files whose task is still `queued` or
`processing` are skipped. Dry run:

```bash
docker exec ytdownloader-php-fpm php bin/console app:library:prune --dry-run
```

## 💾 Disk space

The download volume is checked before every new task; while free space is below
the configured minimum (5 GB by default) the UI, REST API v1/v2 (507) and Telegram
bot reject new downloads. The threshold is edited on Admin → Settings → Disk space
(in MB; `0` turns the check off); `MIN_FREE_DISK_MB` in `.env` stays the factory
default used until an admin saves a value. Orphan files are pruned hourly by the
`downloads-prune` supervisor program, and `make docker-prune` now removes the
unused build cache. Stale `var/log` files are purged on deploy.

Manual cleanup and the list of volumes that must never be deleted:
[docs/runbook/disk-space.md](docs/runbook/disk-space.md).

Downloads use a 6-hour yt-dlp timeout (`yt_dlp.timeout`); the Telegram probe
keeps its 20-second timeout. **Reset Stuck** in the admin Active Tasks page skips
tasks whose download is still running, so it never starts a second download for
the same task.

## 🤖 Telegram bot

1. **Initialize**:
      - Enable the bot in `.env.local`: `TELEGRAM_BOT_ENABLED=true`
      - Set your bot token: `TELEGRAM_BOT_TOKEN=change_me_please`
      - Set the public host URL: `TELEGRAM_HOST_URL=https://<APP_DOMAIN>`
      - Set a webhook secret: `TELEGRAM_WEBHOOK_SECRET=<random hex>`. The hook
        rejects requests without the matching
        `X-Telegram-Bot-Api-Secret-Token` header.
      - For files up to 2 GB, run the local Bot API server from
        `docker/docker-compose.prod.yml` (`telegram-bot-api`), set
        `TELEGRAM_API_BASE_URL=http://telegram-bot-api:8081` and
        `TELEGRAM_MAX_UPLOAD_MB=2000` (ADR-0008). Without it the bot falls back
        to the cloud API and its 50 MB upload limit.
      - Telegram downloads are size-guarded against `TELEGRAM_MAX_UPLOAD_MB`
        in three layers: a metadata size estimate rejects before the transfer
        starts, a transfer cap makes the downloader abort oversized transfers
        the moment the size becomes known, and a final guard removes any file
        that still completed over the limit. Rejections never retry, never
        reach the library, and the bot asks the requester to choose another
        quality.
      - Register the webhook:
         ```bash
         make telegram-bot-hook
         ```
      - To remove the webhook:
         ```bash
         make telegram-bot-unhook
         ```
2. **Linking**: `/login` sends a one-time link to `/telegram/link`; the user
   signs in with the normal web form and confirms. The profile page shows the
   linked account and has an Unlink button. Without a link the bot does nothing.
3. **Commands**: the bot shows no reply keyboard. Its commands are registered
   with Telegram at container start (`app:telegram-commands`), so they are always
   available in the Menu button next to the input field and are listed by `/help`.
      ```
      /start  - start bot
      /login  - link a site account
      /logout - unlink and cancel queued downloads
      /cancel - cancel queued downloads
      /status - list active downloads
      /help   - commands
      ```
4. **Downloads**: send an `https://` link, choose `Best`, `Moderate`, `Poor`
   or `Audio`. Pure playlists/channels are rejected. The file is delivered to
   the requester's chat and then deleted from the server and the library.
   Failed deliveries keep the file and send a link to the web library.
   While a Telegram download runs, the bot edits one progress message every
   interval configured in **Admin → Settings** (5 minutes by default; `0`
   disables it). When a download finally fails, the bot sends the stored reason
   with a **Re-download** button; the same action is available on the admin
   Active Tasks page.

## 🔐 REST API v1 (JWT)

All API endpoints are prefixed with `/api/v1` and require a Bearer token, except the login endpoint.

### 1) Login (get JWT token)

**Request**
```
POST /api/v1/auth/login
Content-Type: application/json

{
   "email": "admin@admin.local",
   "password": "admin123456"
}
```

**Response**
```
{
   "token": "<jwt>"
}
```

### 2) Authenticated requests

Add the JWT token to the `Authorization` header:
```
Authorization: Bearer <jwt>
```

### 3) Get current user

```
GET /api/v1/auth/me
Authorization: Bearer <jwt>
```

### 4) Logout (client-side)

JWT is stateless, so logout just tells the client to discard the token:
```
POST /api/v1/auth/logout
Authorization: Bearer <jwt>
```

### 5) Add new download

```
POST /api/v1/download/create
Authorization: Bearer <jwt>
Content-Type: application/json

{
   "url": "https://example.com",
   "quality": "best"  // best|moderate|poor|audio
}
```

When an admin turns off the web download intake in **Admin → Settings**, this endpoint
returns `403 Forbidden` (`application/problem+json`) and creates no task. The Telegram bot
keeps working, and already downloaded files stay available through the source endpoints.

### 6) List downloaded files

```
GET /api/v1/source?order=desc
Authorization: Bearer <jwt>
```

### 7) Download file by id

```
GET /api/v1/source/{id}/download
Authorization: Bearer <jwt>
```

### 8) Delete file by id

```
DELETE /api/v1/source/{id}
Authorization: Bearer <jwt>
```

## 🔐 REST API v2 (JWT + Refresh token)

All API endpoints are prefixed with `/api/v2`. The login endpoint returns a JWT plus a refresh token. Login and token refresh are public; all other endpoints require a Bearer token. When the JWT expires, call refresh to get a new pair.

### 1) Login (get JWT + refresh token)

**Request**
```
POST /api/v2/auth/login
Content-Type: application/json

{
   "email": "admin@admin.local",
   "password": "admin123456"
}
```

**Response**
```
{
   "token": "<jwt>",
   "refresh_token": "<refresh_token>",
   "refresh_token_expires_at": "2026-01-31T12:00:00+00:00"
}
```

### 2) Authenticated requests

Add the JWT token to the `Authorization` header:
```
Authorization: Bearer <jwt>
```

### 3) Refresh tokens

**Request**
```
POST /api/v2/auth/refresh
Content-Type: application/json

{
   "refresh_token": "<refresh_token>"
}
```

**Response**
```
{
   "token": "<jwt>",
   "refresh_token": "<refresh_token>",
   "refresh_token_expires_at": "2026-01-31T12:00:00+00:00"
}
```

### 4) Get current user

```
GET /api/v2/auth/me
Authorization: Bearer <jwt>
```

### 5) Logout

```
POST /api/v2/auth/logout
Authorization: Bearer <jwt>
```

### 6) Add new download

```
POST /api/v2/download/create
Authorization: Bearer <jwt>
Content-Type: application/json

{
   "url": "https://example.com",
   "quality": "best"  // best|moderate|poor|audio
}
```

When an admin turns off the web download intake in **Admin → Settings**, this endpoint
returns `403 Forbidden` (`application/problem+json`) and creates no task. The Telegram bot
keeps working, and already downloaded files stay available through the source endpoints.

### 7) List downloaded files

```
GET /api/v2/source?order=desc
Authorization: Bearer <jwt>
```

### 8) Download file by id

```
GET /api/v2/source/{id}/download
Authorization: Bearer <jwt>
```

### 9) Delete file by id

```
DELETE /api/v2/source/{id}
Authorization: Bearer <jwt>
```

## 📝 Roadmap

- [x] Admin dashboard
- [x] Background video downloads (queues)
- [x] Download statistics counter
- [x] Download status notifications
- [x] Test coverage
- [x] Health check endpoint
- [x] YouTube cache/cookies optimization (avoid anti-bot detection)
- [x] Telegram bot integration
- [x] REST API implementation
- [x] Fix playlist special characters
- [x] Refactor to services
- [x] Automation script
- [x] Own yt-dlp wrapper
