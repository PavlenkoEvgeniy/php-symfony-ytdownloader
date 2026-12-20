#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${ROOT_DIR}/docker/.env"

if [ -z "${YTDLP_USERNAME:-}" ] || [ -z "${YTDLP_PASSWORD:-}" ]; then
    echo "[youtube-credentials] YTDLP_USERNAME/YTDLP_PASSWORD are not set; keeping docker/.env unchanged."
    exit 0
fi

case "${YTDLP_USERNAME}${YTDLP_PASSWORD}" in
    *$'\n'*|*$'\r'*)
        echo "[youtube-credentials] Credentials must not contain line breaks." >&2
        exit 1
        ;;
esac

if [ ! -f "${ENV_FILE}" ]; then
    echo "[youtube-credentials] Missing ${ENV_FILE}; run make env-setup first." >&2
    exit 1
fi

TMP_FILE="$(mktemp "${ENV_FILE}.XXXXXX")"
trap 'rm -f "${TMP_FILE}"' EXIT
grep -vE '^YTDLP_(USERNAME|PASSWORD)=' "${ENV_FILE}" > "${TMP_FILE}" || true
printf 'YTDLP_USERNAME=%s\nYTDLP_PASSWORD=%s\n' "${YTDLP_USERNAME}" "${YTDLP_PASSWORD}" >> "${TMP_FILE}"
chmod 600 "${TMP_FILE}"
mv "${TMP_FILE}" "${ENV_FILE}"
trap - EXIT
echo "[youtube-credentials] Updated YouTube account credentials in docker/.env."
