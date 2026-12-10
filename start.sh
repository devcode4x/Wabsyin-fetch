#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8000}"
POT_PORT="${POT_PORT:-4416}"
POT_HOST="${POT_HOST:-127.0.0.1}"
WORKERS="${WEB_CONCURRENCY:-1}"

mkdir -p "${YTDLP_CACHE_DIR:-/tmp/yt-dlp-cache}"

node /opt/bgutil/server/build/main.js \
  --host "$POT_HOST" \
  --port "$POT_PORT" &
POT_PID=$!

uvicorn app.main:app \
  --host 0.0.0.0 \
  --port "$PORT" \
  --workers "$WORKERS" \
  --proxy-headers \
  --forwarded-allow-ips="*" &
API_PID=$!

terminate() {
  kill "$API_PID" "$POT_PID" 2>/dev/null || true
  wait "$API_PID" "$POT_PID" 2>/dev/null || true
}

trap terminate EXIT INT TERM

while kill -0 "$API_PID" 2>/dev/null && kill -0 "$POT_PID" 2>/dev/null; do
  sleep 2
done

if ! kill -0 "$API_PID" 2>/dev/null; then
  wait "$API_PID"
else
  wait "$POT_PID"
fi
