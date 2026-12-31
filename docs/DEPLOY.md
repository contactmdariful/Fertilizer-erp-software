# cPanel-এ ডিপ্লয়

## কীভাবে সাজানো
- অ্যাপের কোড ও `.env` থাকে `~/apps/erp`-এ, ওয়েব ফোল্ডারের বাইরে।
- সাবডোমেনের ফোল্ডারে যায় শুধু `public/`-এর ফাইল। সেখানকার `php.ini`, `.user.ini`, `.well-known` ও cPanel-এর `.htaccess` অংশ থাকে।
- সার্ভারে `rsync` বা Node লাগে না। PHP 8.3, cron ও SSH লাগে।
- ডাটা থাকে MySQL ডাটাবেসে ও `~/apps/erp/storage`-এ; ডিপ্লয়ে এগুলো মোছে না।

## GitHub secrets (Settings → Secrets and variables → Actions)
| Secret | মান |
| --- | --- |
| `SSH_HOST`, `SSH_PORT`, `SSH_USER` | cPanel SSH-এর তথ্য |
| `SSH_PRIVATE_KEY`, `SSH_KEY_PASSPHRASE` | cPanel-এ Authorize করা key |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL ডাটাবেস (ইউজারকে ALL PRIVILEGES দেওয়া) |
| `OWNER_MOBILE`, `OWNER_PASSWORD` | প্রথম মালিক অ্যাকাউন্ট (11 সংখ্যার নম্বর, 8+ অক্ষরের পাসওয়ার্ড) |
| `OWNER_NAME` (ঐচ্ছিক) | মালিকের নাম |
| `SSH_KNOWN_HOSTS` (ঐচ্ছিক, দেওয়া ভালো) | সার্ভারের host key। না দিলে প্রথম দেখায় যা পাওয়া যায় তা মেনে নেওয়া হয় |
| `APP_KEY` (ঐচ্ছিক) | না দিলে সার্ভারে একবার তৈরি হয়ে থেকে যায় |

Variables (ঐচ্ছিক): `APP_DOMAIN` (ডিফল্ট `erp.qafely.com`), `PHP_BIN`।

## ডিপ্লয় চালানো
Actions → **test-and-deploy** → **Run workflow** (`main`), অথবা `main`-এ এমন push যার commit message-এ `[deploy]` আছে। টেস্ট ফেল করলে কিছুই আপলোড হয় না। আপলোডের আগে ডাটাবেস ব্যাকআপ নেওয়া হয়। শেষে লাইভ সাইট যাচাই হয়।

## পরে
- মালিক লগইন করার পর পাসওয়ার্ড বদলান, তারপর `OWNER_PASSWORD` secret মুছে দিতে পারেন।
- সেটিংস → ব্যাকআপ থেকে মাঝে মাঝে ফাইল ডাউনলোড করে বাইরে রাখুন।
- লগ: `~/apps/erp/storage/logs/`
- পাসওয়ার্ড ভুলে গেলে (SSH, `~/apps/erp`-এ): `OWNER_PASSWORD='নতুন-পাসওয়ার্ড' /opt/cpanel/ea-php83/root/usr/bin/php artisan app:install --reset-password`
- ব্যাকআপ ফেরানো: খালি ডাটাবেসে `artisan migrate`, তারপর `gunzip -c backup-….sql.gz | mysql -u USER -p DBNAME`।
