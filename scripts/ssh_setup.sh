#!/usr/bin/env bash
# Prepare "ssh server" on the runner. Used by the workflows; reads the repository secrets from the environment.
set -euo pipefail
for v in SSH_HOST SSH_PORT SSH_USER SSH_PRIVATE_KEY; do
  [ -n "${!v:-}" ] || { echo "::error::Secret $v is missing"; exit 1; }
done
install -m 700 -d ~/.ssh
printf '%s\n' "$SSH_PRIVATE_KEY" | tr -d '\r' > ~/.ssh/id_deploy
chmod 600 ~/.ssh/id_deploy
if [ -n "${SSH_KNOWN_HOSTS:-}" ]; then
  printf '%s\n' "$SSH_KNOWN_HOSTS" > ~/.ssh/known_hosts
else
  # No pinned host key yet: take what the server presents and show its fingerprint so it can be checked.
  ssh-keyscan -T 20 -p "$SSH_PORT" "$SSH_HOST" > ~/.ssh/known_hosts 2>/dev/null
  [ -s ~/.ssh/known_hosts ] || { echo "::error::The server did not answer on the SSH port"; exit 1; }
  echo "::warning::SSH_KNOWN_HOSTS is not set, so the host key was accepted on first sight"
  ssh-keygen -lf ~/.ssh/known_hosts | awk '{print "host key:", $2, $NF}'
fi
printf 'Host server\n HostName %s\n Port %s\n User %s\n StrictHostKeyChecking yes\n ConnectTimeout 30\n' "$SSH_HOST" "$SSH_PORT" "$SSH_USER" > ~/.ssh/config
eval "$(ssh-agent -s)" > /dev/null
askpass="$(mktemp)"
printf '#!/bin/sh\nprintf "%%s\\n" "$SSH_KEY_PASSPHRASE"\n' > "$askpass"
chmod 700 "$askpass"
SSH_ASKPASS="$askpass" SSH_ASKPASS_REQUIRE=force ssh-add ~/.ssh/id_deploy < /dev/null > /dev/null 2>&1 \
  || { echo "::error::The private key could not be opened; check SSH_PRIVATE_KEY and SSH_KEY_PASSPHRASE"; exit 1; }
rm -f "$askpass"
echo "SSH_AUTH_SOCK=$SSH_AUTH_SOCK" >> "${GITHUB_ENV:-/dev/null}"
