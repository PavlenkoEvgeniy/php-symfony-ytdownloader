#!/usr/bin/env bash
#
# Renders the production egress proxy configuration (ADR-0018) from
# docker/.env into docker/xray.config.json, which compose mounts read-only into
# the xray container. The official image has no shell to substitute variables
# at runtime, so the substitution happens here, before the stack starts.
#
# Values may also come from the environment; those take precedence over
# docker/.env. The rendered file is gitignored and holds connection secrets.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DOCKER_ENV="${ROOT_DIR}/docker/.env"
TEMPLATE="${ROOT_DIR}/docker/sourcefiles/xray/config.template.json"
OUTPUT="${ROOT_DIR}/docker/xray.config.json"

die() {
    echo "[xray:render] $*" >&2
    exit 1
}

read_value() {
    local name="$1"

    if [ -n "${!name:-}" ]; then
        printf '%s' "${!name}"
        return
    fi

    if [ -f "${DOCKER_ENV}" ]; then
        sed -n "s/^${name}=//p" "${DOCKER_ENV}" | tail -n 1 | sed -e 's/^"//' -e 's/"$//'
    fi
}

check_chars() {
    case "$2" in
        *[\|\&\ \\]*)
            die "$1 contains characters the renderer cannot substitute (pipe, ampersand or space)"
            ;;
    esac
}

VLESS_SERVER="$(read_value VLESS_SERVER)"
VLESS_PORT="$(read_value VLESS_PORT)"
VLESS_ID="$(read_value VLESS_ID)"
VLESS_FLOW="$(read_value VLESS_FLOW)"
VLESS_SNI="$(read_value VLESS_SNI)"
VLESS_FINGERPRINT="$(read_value VLESS_FINGERPRINT)"
VLESS_PUBLIC_KEY="$(read_value VLESS_PUBLIC_KEY)"
VLESS_SHORT_ID="$(read_value VLESS_SHORT_ID)"

[ -n "${VLESS_SERVER}" ] || die "VLESS_SERVER is not set (docker/.env or environment)"
[ -n "${VLESS_ID}" ] || die "VLESS_ID is not set (docker/.env or environment)"
[ -n "${VLESS_SNI}" ] || die "VLESS_SNI is not set (docker/.env or environment)"
[ -n "${VLESS_PUBLIC_KEY}" ] || die "VLESS_PUBLIC_KEY is not set (docker/.env or environment)"

VLESS_PORT="${VLESS_PORT:-443}"
VLESS_FINGERPRINT="${VLESS_FINGERPRINT:-chrome}"

check_chars VLESS_SERVER "${VLESS_SERVER}"
check_chars VLESS_PORT "${VLESS_PORT}"
check_chars VLESS_ID "${VLESS_ID}"
check_chars VLESS_FLOW "${VLESS_FLOW}"
check_chars VLESS_SNI "${VLESS_SNI}"
check_chars VLESS_FINGERPRINT "${VLESS_FINGERPRINT}"
check_chars VLESS_PUBLIC_KEY "${VLESS_PUBLIC_KEY}"
check_chars VLESS_SHORT_ID "${VLESS_SHORT_ID}"

umask 077

sed \
    -e "s|__VLESS_SERVER__|${VLESS_SERVER}|g" \
    -e "s|__VLESS_PORT__|${VLESS_PORT}|g" \
    -e "s|__VLESS_ID__|${VLESS_ID}|g" \
    -e "s|__VLESS_FLOW__|${VLESS_FLOW}|g" \
    -e "s|__VLESS_SNI__|${VLESS_SNI}|g" \
    -e "s|__VLESS_FINGERPRINT__|${VLESS_FINGERPRINT}|g" \
    -e "s|__VLESS_PUBLIC_KEY__|${VLESS_PUBLIC_KEY}|g" \
    -e "s|__VLESS_SHORT_ID__|${VLESS_SHORT_ID}|g" \
    "${TEMPLATE}" > "${OUTPUT}.tmp"

if command -v python3 >/dev/null 2>&1; then
    python3 -c 'import json, sys; json.load(open(sys.argv[1]))' "${OUTPUT}.tmp" \
        || die "rendered configuration is not valid JSON"
fi

mv "${OUTPUT}.tmp" "${OUTPUT}"

# The pinned xray image runs as uid/gid 65532 and cannot read a root-owned file,
# so the deploy (root) hands the rendered configuration to that user. A local
# run cannot chown; it leaves the file readable so the container can start.
if [ "$(id -u)" -eq 0 ]; then
    chown 65532:65532 "${OUTPUT}"
    chmod 0600 "${OUTPUT}"
else
    chmod 0644 "${OUTPUT}"
fi

echo "[xray:render] Wrote ${OUTPUT}"
