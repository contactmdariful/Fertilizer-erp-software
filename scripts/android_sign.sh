#!/usr/bin/env bash
# Sign the APK with the shop's own key. The key is made once and kept on the hosting account
# (~/apps/android-signing, outside every web folder), never in this repository.
# The same key every time means a new version installs over the old one.
set -euo pipefail
in="$1" out="$2"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
cd "$work"
if ssh server 'test -s apps/android-signing/release.p12 && test -s apps/android-signing/pass'; then
  ssh server 'cat apps/android-signing/release.p12' > release.p12
  ssh server 'cat apps/android-signing/pass' > pass
else
  openssl rand -hex 24 > pass
  keytool -genkeypair -storetype PKCS12 -keystore release.p12 -storepass:file pass -keypass:file pass \
    -alias sarkhata -keyalg RSA -keysize 4096 -validity 10000 -dname "CN=Sar Khata, C=BD"
  ssh server 'umask 077; mkdir -p apps/android-signing && cat > apps/android-signing/pass' < pass
  ssh server 'umask 077; cat > apps/android-signing/release.p12' < release.p12
  echo "A new signing key was created on the server."
fi
cd - > /dev/null
tools="$(ls -d "$ANDROID_HOME"/build-tools/* | sort -V | tail -1)"
"$tools/apksigner" sign --ks "$work/release.p12" --ks-key-alias sarkhata --ks-pass "file:$work/pass" --out "$out" "$in"
"$tools/apksigner" verify --print-certs "$out" | grep -m1 'SHA-256'
