# Runs on the server (sent over SSH). The workflow sets: DOMAIN, PHP, OWNER_NAME, OWNER_MOBILE, OWNER_PASSWORD.
# Before this runs, the new code is in ~/apps/erp.new and the new settings (without APP_KEY) in ~/apps/erp.env.new.
# The app stays outside the web folder; only the contents of public/ are copied into the domain's folder.
set -euo pipefail
APP="$HOME/apps/erp"
NEW="$HOME/apps/erp.new"

[ -x "$PHP" ] || { echo "::error::PHP 8.3 was not found on the server"; exit 1; }
ROOT=$(uapi --output=json DomainInfo single_domain_data domain="$DOMAIN" | grep -o '"documentroot":"[^"]*"' | head -1 | cut -d'"' -f4 | sed 's#\\/#/#g')
case "$ROOT" in "$HOME"/?*) ;; *) echo "::error::Could not find the folder of $DOMAIN"; exit 1 ;; esac
[ "$ROOT" != "$HOME/public_html" ] || { echo "::error::Refusing to publish into the main site folder"; exit 1; }
# never publish over some other site
if [ ! -f "$ROOT/.sarkhata" ] && { [ -e "$ROOT/index.php" ] || [ -e "$ROOT/index.html" ]; }; then
  echo "::error::The domain folder already holds another site"; exit 1
fi
[ ! -e "$APP" ] || [ -f "$APP/artisan" ] || { echo "::error::apps/erp exists and is not this app"; exit 1; }

# keep the existing encryption key; make one only on the first install
KEY_LINE=$(grep -m1 '^APP_KEY=' "$APP/.env" 2>/dev/null || true)
if ! grep -q '^APP_KEY=' "$HOME/apps/erp.env.new"; then
  [ -n "$KEY_LINE" ] || KEY_LINE="APP_KEY=\"base64:$("$PHP" -r 'echo base64_encode(random_bytes(32));')\""
  printf '%s\n' "$KEY_LINE" >> "$HOME/apps/erp.env.new"
fi

# back up with the running version before anything changes
if [ -f "$APP/artisan" ]; then (cd "$APP" && "$PHP" artisan backup:db) || echo "::warning::No backup was made"; fi

rm -rf "$HOME/apps/erp.old"
if [ -d "$APP" ]; then
  mv "$APP" "$HOME/apps/erp.old"
  if [ -d "$HOME/apps/erp.old/storage" ]; then
    rm -rf "$NEW/storage"
    mv "$HOME/apps/erp.old/storage" "$NEW/storage"
  fi
fi
mv "$NEW" "$APP"
mv "$HOME/apps/erp.env.new" "$APP/.env"
chmod 700 "$HOME/apps"
chmod 600 "$APP/.env"
cd "$APP"
# the package does not carry empty folders
mkdir -p storage/app/private storage/logs storage/framework/{cache/data,sessions,views} bootstrap/cache
chmod -R u+rwX storage bootstrap/cache
rm -f bootstrap/cache/*.php
"$PHP" artisan migrate --force
if [ -n "${OWNER_MOBILE:-}" ] && [ -n "${OWNER_PASSWORD:-}" ]; then
  "$PHP" artisan app:install
else
  echo "::warning::OWNER_MOBILE / OWNER_PASSWORD are not set, so no owner account was created yet"
fi
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

# web server PHP version for this domain only
uapi LangPHP php_set_vhost_versions version=ea-php83 vhost="$DOMAIN" | grep -q 'status: 1' \
  || echo "::warning::Could not set PHP 8.3 for the domain; set it in MultiPHP Manager"

# publish public/ ; php.ini, .user.ini, .well-known, cgi-bin and cPanel's own .htaccess blocks stay
rm -rf "$ROOT/build"
cp -R public/build public/manifest.webmanifest public/sw.js public/robots.txt public/icon-192.png public/icon-512.png "$ROOT/"
[ ! -f public/favicon.ico ] || cp public/favicon.ico "$ROOT/"
sed "s#__DIR__\.'/\.\./#'$APP/#g" public/index.php > "$ROOT/index.php"
CPANEL=$(sed -n '/BEGIN cPanel-generated/,/END cPanel-generated/p' "$ROOT/.htaccess" 2>/dev/null || true)
{
  cat <<'HT'
# written by the deploy script
Options -Indexes
<FilesMatch "^(php\.ini|\.user\.ini|\.sarkhata)$">
    Require all denied
</FilesMatch>
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTPS} !=on
    RewriteCond %{REQUEST_URI} !^/\.well-known/
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
</IfModule>

HT
  cat public/.htaccess
  printf '\n%s\n' "$CPANEL"
} > "$ROOT/.htaccess.new"
mv "$ROOT/.htaccess.new" "$ROOT/.htaccess"
chmod 644 "$ROOT/.htaccess" "$ROOT/index.php"
touch "$ROOT/.sarkhata"

# scheduler: SMS queue, nightly backup, daily summary
LINE="* * * * * cd $APP && $PHP artisan schedule:run >/dev/null 2>&1"
if current=$(crontab -l 2>&1); then :; elif [[ "$current" == *"no crontab"* ]]; then current=""; else current="unreadable"; fi
if [ "$current" = "unreadable" ]; then
  echo "::warning::Could not read the cron list; add the scheduler line in cPanel"
elif ! grep -qF "cd $APP && " <<< "$current"; then
  { [ -z "$current" ] || printf '%s\n' "$current"; printf '%s\n' "$LINE"; } | crontab -
  echo "scheduler cron added"
fi
rm -rf "$HOME/apps/erp.old"
echo "deployed"
