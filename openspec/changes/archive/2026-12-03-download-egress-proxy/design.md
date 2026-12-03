# Design

## Context

YouTube started answering every extraction request from the production host's
IPv4 with "Sign in to confirm you're not a bot" (2026-12-03). The host is a
datacenter VPS, which YouTube increasingly treats as a bot source. The
container was tested with every player client, with and without the container's
Chromium cookie profile, and with the latest yt-dlp release: all blocked.
Instagram and TikTok still work from the same address, and the same YouTube
link works through the host's IPv6 and through the operator's VPN. The bot's
link probe and the downloader both invoke the yt-dlp binary, so one egress
change covers the whole download flow.

ADR-0018 records the decision to run production downloads through the proxy.

## Goals / Non-Goals

**Goals:**

- YouTube downloads work while the host IPv4 is blocked.
- No application-code change: the probe and the downloader keep using the same
  yt-dlp binary and options.
- Local development and CI keep direct egress.
- Connection secrets stay out of version control.

**Non-Goals:**

- Per-site routing (YouTube only).
- Automatic failover between the proxy and direct egress.
- Fixing IPv6 egress or replacing the VPN provider.

## Decisions

- **An in-network Xray client with a SOCKS5 inbound.** The operator already
  has a VLESS + Reality endpoint; Xray connects to it and publishes
  `xray:1080` on the Docker network only, so nothing is exposed outside the
  stack. Downloads use `socks5h`, so names are resolved at the exit node.
- **Configure yt-dlp through its system configuration file, not through the
  application.** The production compose override mounts `/etc/yt-dlp.conf`
  with `--proxy`. yt-dlp reads it for every invocation — probe, size estimate
  and download — and explicit command-line options keep precedence. The PHP
  code, its tests and the base compose file do not change.
- **The proxy ships only in the production override.** Local development and
  CI run without it; the base compose file has no proxy service and no mount.
- **The Xray configuration is rendered on the host at deploy time.** The
  official `xray-core` image is built from scratch and has no shell, so it
  cannot substitute environment variables itself. A repository template plus
  `bin/render-xray-config.sh` produce `docker/xray.config.json` (gitignored)
  from `docker/.env`, which the container mounts read-only. The script fails
  fast when a value is missing, before any container starts. The pinned image
  runs as a non-root user (uid 65532), so the deploy, which renders as root,
  hands the file to that user with mode 0600; a local non-root run falls back
  to mode 0644 so the container can still read it.
- **Secrets live in `docker/.env` on the server**, next to the database and
  Redis secrets, and are never committed.

## Risks / Trade-offs

- The VPN's bandwidth and quota become the download ceiling; large video files
  cost the provider's traffic.
- The exit IP can be flagged in turn. Switching providers is an env change
  plus a deploy; the template stays generic.
- All platforms go through the proxy. A per-site split would require
  application code and is deliberately out of scope.
- The proxy is a single point of failure: while it is unreachable, link probes
  answer the existing "could not read this link" reply and downloads fail
  instead of silently falling back to the blocked direct egress.
- The rendered configuration is a deployment artifact outside git. It must be
  rendered again after a manual checkout and before `make restart`.

## Migration Plan

1. Add the `VLESS_*` values to `docker/.env` on the server.
2. Deploy the release; the deploy step renders the Xray configuration before
   the stack starts.
3. Verify the egress IP through the proxy, a successful link probe and a real
   YouTube download from the deployed container.
