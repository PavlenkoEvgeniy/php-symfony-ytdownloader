# Proposal

## Why

On 2026-12-03 the Telegram bot answered "Could not read this link." for a
YouTube Short. The production host's IPv4 has been flagged by YouTube: every
video and every yt-dlp player client fails with "Sign in to confirm you're not
a bot", with and without the container's cookie profile. The same link
downloaded normally two hours earlier, and Instagram still works, so this is IP
reputation of the VPS, not the link or the tool. YouTube is a core source, so
while the block lasts the bot and both APIs cannot fetch YouTube at all.

No GitHub issue exists for this work; the affected capability is the new
`download-egress`.

## What Changes

- The production stack gains an egress proxy: an in-network Xray client
  connects to the operator's VLESS + Reality endpoint and exposes a SOCKS5
  proxy on the private Docker network.
- yt-dlp in production performs all its network traffic (link probe, size
  estimate, media transfer) through that proxy, configured by yt-dlp's system
  configuration file; command-line options still take precedence.
- The proxy connection details are supplied at deployment time through the
  untracked `docker/.env`; the repository carries only a template and the
  render step. Local development and CI keep direct egress.

## Capabilities

### New Capabilities

- `download-egress`: download traffic leaves the host through the configured
  proxy.

### Modified Capabilities

- None.

## Impact

- A new production-only service, one mounted yt-dlp configuration file, a
  render script and one deploy step.
- All yt-dlp platforms (YouTube, Instagram, TikTok) share the proxy.
- No database migration and no application-code change.

Out of scope:

- Routing only YouTube through the proxy while other platforms stay direct.
- IPv6 egress.
- Automatic failover between the proxy and direct egress.
