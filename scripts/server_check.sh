# Runs on the server. Looks only; changes nothing. The workflow log is public, so print no names or paths of other things.
domain=erp.qafely.com
echo "shell ok; home is under /home: $([[ $HOME == /home* ]] && echo yes || echo no)"
for c in rsync uapi crontab curl gzip; do printf '%s: %s\n' "$c" "$(command -v "$c" >/dev/null && echo yes || echo NO)"; done
for p in php /usr/local/bin/php /opt/cpanel/ea-php8{3,4}/root/usr/bin/php /opt/alt/php8{3,4}/usr/bin/php; do
  command -v "$p" >/dev/null 2>&1 || continue
  "$p" -r 'echo PHP_BINARY, " ", PHP_VERSION, " ", PHP_SAPI, " missing:"; foreach (["pdo_mysql","mbstring","gd","zip","bcmath","intl","openssl","ctype","dom","fileinfo","tokenizer","xml","curl"] as $e) if (!extension_loaded($e)) echo " ", $e; echo PHP_EOL;' 2>/dev/null
done
info=$(uapi --output=json DomainInfo single_domain_data domain=$domain 2>/dev/null)
root=$(printf '%s' "$info" | grep -o '"documentroot":"[^"]*"' | head -1 | cut -d'"' -f4 | sed 's#\\/#/#g')
echo "docroot (relative to home): ${root#$HOME/}"
echo "docroot contents:"; ls -A "$root" 2>/dev/null | head -30
echo ".htaccess lines: $(wc -l < "$root/.htaccess" 2>/dev/null || echo 0)"
grep -iE '^(# BEGIN|# php|AddHandler|AddType)' "$root/.htaccess" 2>/dev/null
echo "vhost php:"; uapi --output=json LangPHP php_get_vhost_versions 2>/dev/null | tr '{' '\n' | grep "\"$domain\"" | grep -oE '"(version|phpversion_source|php_fpm)":[^,}]*'
echo "installed:"; uapi --output=json LangPHP php_get_installed_versions 2>/dev/null | grep -oE '"ea-php[0-9]+"|"alt-php[0-9]+"' | tr '\n' ' '; echo
echo "app folder exists: $([ -e "$HOME/apps/erp" ] && echo yes || echo no)"
