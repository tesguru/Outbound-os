#!/bin/bash
# ReachDraft MAC verification bridge.
# Starts the local SOCKS5 SMTP proxy and keeps a reverse SSH tunnel open to the
# VPS so Reacher's SMTP checks exit through this Mac (where port 25 works).
#
# Configure once:
#   ssh-keygen -t ed25519 -N "" -f ~/.ssh/reachdraft_vps
#   ssh-copy-id -i ~/.ssh/reachdraft_vps.pub root@135.126.197.32
#
# Then run:
#   bash scripts/mac_verification_bridge.sh
#
# Optional env overrides: VPS_HOST, VPS_USER, VPS_KEY, VPS_PROXY_PORT,
# LOCAL_PROXY_HOST, LOCAL_PROXY_PORT, PROJECT_DIR.

set -u

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="${PROJECT_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"
VPS_HOST="${VPS_HOST:-135.126.197.32}"
VPS_USER="${VPS_USER:-root}"
VPS_KEY="${VPS_KEY:-$HOME/.ssh/reachdraft_vps}"
VPS_PROXY_PORT="${VPS_PROXY_PORT:-11080}"
LOCAL_PROXY_HOST="${LOCAL_PROXY_HOST:-127.0.0.1}"
LOCAL_PROXY_PORT="${LOCAL_PROXY_PORT:-1080}"
LOG_DIR="${LOG_DIR:-$HOME/.reachdraft}"
PROXY_SCRIPT="${PROXY_SCRIPT:-$PROJECT_DIR/scripts/mac_smtp_socks5.py}"
PROXY_LOG="$LOG_DIR/socks5.log"
TUNNEL_LOG="$LOG_DIR/tunnel.log"

mkdir -p "$LOG_DIR"

log() {
    printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"
}

start_proxy() {
    if nc -z "$LOCAL_PROXY_HOST" "$LOCAL_PROXY_PORT" >/dev/null 2>&1; then
        log "SOCKS5 proxy already running on $LOCAL_PROXY_HOST:$LOCAL_PROXY_PORT"
        return
    fi
    log "Starting SOCKS5 proxy on $LOCAL_PROXY_HOST:$LOCAL_PROXY_PORT (SMTP port 25 only)"
    nohup python3 "$PROXY_SCRIPT" \
        --host "$LOCAL_PROXY_HOST" \
        --port "$LOCAL_PROXY_PORT" \
        --ports 25 \
        >>"$PROXY_LOG" 2>&1 &
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        sleep 0.5
        if nc -z "$LOCAL_PROXY_HOST" "$LOCAL_PROXY_PORT" >/dev/null 2>&1; then
            log "SOCKS5 proxy ready"
            return
        fi
    done
    log "ERROR: SOCKS5 proxy failed to start; see $PROXY_LOG"
    exit 1
}

start_proxy

log "Opening reverse SSH tunnel: VPS 127.0.0.1:$VPS_PROXY_PORT -> Mac $LOCAL_PROXY_HOST:$LOCAL_PROXY_PORT"
while true; do
    ssh -N \
        -i "$VPS_KEY" \
        -o BatchMode=yes \
        -o ExitOnForwardFailure=yes \
        -o ServerAliveInterval=30 \
        -o ServerAliveCountMax=3 \
        -o StrictHostKeyChecking=accept-new \
        -R "127.0.0.1:${VPS_PROXY_PORT}:${LOCAL_PROXY_HOST}:${LOCAL_PROXY_PORT}" \
        "${VPS_USER}@${VPS_HOST}" \
        >>"$TUNNEL_LOG" 2>&1
    code=$?
    log "SSH tunnel exited (status $code); retrying in 5s"
    sleep 5
done
