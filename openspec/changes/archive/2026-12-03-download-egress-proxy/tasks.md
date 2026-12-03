# Tasks

## 1. Egress proxy service

- [x] 1.1 Add the Xray configuration template under `docker/sourcefiles/xray/`
      with placeholders for the VLESS endpoint, credentials and Reality
      parameters, and `bin/render-xray-config.sh` that renders it into the
      gitignored `docker/xray.config.json` from `docker/.env`, failing fast on
      a missing value. Verify: an incomplete `docker/.env` makes the script
      exit non-zero and name the missing variable; a complete one produces a
      valid JSON file with the values substituted.
- [x] 1.2 Add the `xray` service to `docker/docker-compose.prod.yml`: official
      image, SOCKS5 inbound on the internal network only, rendered
      configuration mounted read-only, restart always. Verify: `docker compose
      -f docker/docker-compose.yml -f docker/docker-compose.prod.yml config`
      resolves the service and keeps the proxy unreachable from the host.
- [x] 1.3 Document the `VLESS_*` values in `docker/.env.example`.
- [x] 1.4 Hand the rendered configuration to the proxy container's user
      (uid 65532): the container could not read the root-owned file and
      restarted with a permission error. Verify: after a deploy that runs the
      render step, the xray container stays up without a manual `chown`.

## 2. yt-dlp egress

- [x] 2.1 Add the production yt-dlp configuration file with the proxy and
      mount it at `/etc/yt-dlp.conf` in the production `php-fpm` service.
      Verify in the running stack: a probe through the deployed container
      succeeds, and `curl --socks5-hostname` from the Xray container reports
      the VPN exit address.

## 3. Deployment

- [x] 3.1 Set the `VLESS_*` values in `docker/.env` on the server and run the
      render step from the deploy workflow before the stack starts.
- [x] 3.2 Deploy and verify: the Telegram probe reads a YouTube link, a real
      download completes through the proxy, and Instagram still works.
- [x] 3.3 Run `make openspec-validate`; run `make lint` and `make test` if any
      application file changed.

## Workflow follow-up

- Commit, push, open a PR, merge it, and cut the release tag.
- After the deploy: run the end-to-end check from the bot.
- Archive the change (`/opsx:archive`) after the release.
- Update the task journal in `$TASKS_DIR/ytdownloader/` (pull --rebase first,
  commit and push).
