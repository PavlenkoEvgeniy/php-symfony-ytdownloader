# Production downloads leave through an egress proxy

On 2026-12-03 YouTube started rejecting every extraction request from the
production host's IPv4 with "Sign in to confirm you're not a bot". The host is
a datacenter VPS; the same address still worked for Instagram, the same link
worked through the host's IPv6, and hours earlier the same link downloaded
normally. The block is IP reputation, and it takes the bot's link probe and all
downloads of the service's core source down with it.

## Decision

The production compose override runs an Xray client in the private Docker
network. It connects to the operator's VLESS + Reality endpoint and exposes a
SOCKS5 proxy as `xray:1080`; no port is published. The production `php-fpm`
service mounts an `/etc/yt-dlp.conf` with `--proxy socks5h://xray:1080`, so
every yt-dlp invocation — the Telegram link probe, the size estimate and the
download — leaves through the VPN. Command-line options keep precedence over
the file, and the application code does not change.

The proxy exists only in the production override: local development and CI
keep direct egress. The Xray configuration is rendered on the host from a
repository template and the untracked `docker/.env` before the stack starts,
because the official image has no shell to substitute variables at runtime.

## Considered Options

- **IPv6 egress** — the host's IPv6 is currently accepted by YouTube and needs
  no external dependency, but it is a different form of the same bet: the
  address belongs to the same provider and can be flagged the same way. It was
  verified as a fallback and rejected as the primary path.
- **YouTube cookies from a logged-in account** — would pass the bot check, but
  ties the service to an account that YouTube can ban, and cookies expire and
  need rotation.
- **Rotating proxies bought from a provider** — the operator already has a
  working endpoint, so paying for a second dependency adds cost without adding
  capability.
- **Retrying until the block lifts** — the block lasted through the whole
  investigation and there is no guarantee it lifts; the service stays broken
  meanwhile.
- **Proxying only YouTube** — yt-dlp's `--proxy` applies to the whole run and
  per-site routing would need application code and tests; out of scope for a
  fix meant to be configuration only.

## Consequences

- All platforms share the proxy's bandwidth and quota; large video downloads
  consume the VPN provider's traffic.
- The exit IP can be blocked in turn. Moving to another endpoint is a change
  of `VLESS_*` values in `docker/.env` and a deploy; the image, template and
  application stay untouched.
- While the proxy is unreachable, YouTube downloads fail instead of falling
  back to the blocked direct egress; the bot answers its existing "could not
  read this link" message.
- The rendered `docker/xray.config.json` is a deployment artifact outside
  version control; it must be rendered again before a manual `make restart`.
- This decision refines ADR-0005: the production image is still pulled
  prebuilt, and the proxy is a deployment-level sidecar, not part of the image.
