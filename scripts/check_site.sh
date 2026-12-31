#!/usr/bin/env bash
# Checks the live site from outside.
set -u
url="$1"; fail=0
expect() { # expect <what> <pattern of accepted status codes> <curl args...>
  local what="$1" want="$2" got; shift 2
  got=$(curl -s -o /dev/null -w '%{http_code}' --retry 3 --retry-delay 5 "$@")
  if [[ "$got" =~ ^($want)$ ]]; then echo "ok   $what ($got)"; else echo "::error::$what returned $got"; fail=1; fi
}
expect "health" 200 "$url/up"
expect "app page" 200 "$url/"
expect "database answers (wrong login refused)" 422 -X POST -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"mobile":"01000000000","password":"not-a-real-one"}' "$url/api/login"
expect "settings file is not public" '403|404' "$url/.env"
expect "php.ini is not public" '403|404' "$url/php.ini"
expect "http goes to https" '301|302' "${url/https:/http:}/"
exit $fail
