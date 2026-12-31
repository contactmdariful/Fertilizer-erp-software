#!/usr/bin/env bash
# Runs inside the emulator step: start the server with demo data, then test the APK against it.
set -euo pipefail
php artisan serve --host=0.0.0.0 --port=8000 > server.log 2>&1 &
server=$!
trap 'kill $server 2>/dev/null || true' EXIT
for _ in $(seq 30); do curl -fs http://127.0.0.1:8000/up > /dev/null && break; sleep 1; done
python3 mobile/ci/seed.py
python3 mobile/ci/smoke.py "$1"
