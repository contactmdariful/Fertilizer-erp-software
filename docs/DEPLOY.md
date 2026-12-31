# cPanel-এ বসানো

## ১. cPanel-এ একবার করতে হবে
1. **সাবডোমেন** তৈরি করুন (যেমন `khata.example.com`)। Document Root দিন `khata/public`।
2. সাবডোমেনে **SSL** চালু করুন (AutoSSL)।
3. **PHP 8.3** বা তার ওপরে বাছুন (MultiPHP Manager)। দরকারি extension: `pdo_mysql`, `mbstring`, `gd`, `zip`, `bcmath`, `intl`।
4. **MySQL ডাটাবেস ও ইউজার** তৈরি করে ইউজারকে ALL PRIVILEGES দিন।
5. **SSH Access** চালু থাকতে হবে। ডিপ্লয়ের জন্য আলাদা একটি key তৈরি করুন (SSH Access → Manage SSH Keys → Generate, তারপর Authorize)। private key-টি শুধু GitHub secret-এ যাবে।

## ২. GitHub → Settings → Secrets and variables → Actions

| Secret | মান |
| --- | --- |
| `SSH_HOST`, `SSH_PORT`, `SSH_USER` | cPanel SSH-এর তথ্য |
| `SSH_PRIVATE_KEY` | ডিপ্লয় key-এর private অংশ (passphrase ছাড়া) |
| `SSH_KNOWN_HOSTS` | `ssh-keyscan -p PORT HOST` এর ফল (হোস্টিং-এর fingerprint-এর সাথে মিলিয়ে নিন) |
| `DEPLOY_PATH` | পুরো পথ, যেমন `/home/USER/khata` |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | ধাপ ৪-এর তথ্য |
| `APP_KEY` | `php artisan key:generate --show` এর ফল। একবার ঠিক করলে **বদলাবেন না**, নইলে সেভ করা SMS API key পড়া যাবে না |
| `APP_URL` | `https://khata.example.com` |
| `OWNER_NAME`, `OWNER_MOBILE`, `OWNER_PASSWORD` | প্রথম মালিক অ্যাকাউন্ট (পাসওয়ার্ড 8 অক্ষর বা বেশি) |

Variables ট্যাবে: সার্ভারের `php` কমান্ড পুরোনো হলে `PHP_BIN` দিন (যেমন `/opt/cpanel/ea-php83/root/usr/bin/php`)। প্রতি push-এ নিজে নিজে ডিপ্লয় চাইলে `DEPLOY_ENABLED` = `true`।

## ৩. ডিপ্লয়
Actions → **test-and-deploy** → **Run workflow** (`main`)। ধাপগুলো: টেস্ট → বিল্ড → আপলোড → ডাটাবেস ব্যাকআপ ও migrate → সাইট যাচাই। টেস্ট ফেল করলে কিছুই আপলোড হয় না।

## ৪. Cron (cPanel → Cron Jobs, প্রতি মিনিটে)
```
* * * * * cd /home/USER/khata && php artisan schedule:run >/dev/null 2>&1
```
SMS পাঠানো, রাতের ব্যাকআপ ও দিনশেষের সারাংশ এটি দিয়ে চলে।

## ৫. বসানোর পরে
- মালিকের নম্বর দিয়ে লগইন করে পাসওয়ার্ড বদলান। তারপর `OWNER_PASSWORD` secret মুছে দিতে পারেন।
- সেটিংস → দোকানের তথ্য; SMS → API ও নিয়ম (BulkSMSBD-তে সার্ভারের IP whitelist লাগতে পারে)।
- মাঝে মাঝে সেটিংস → ব্যাকআপ থেকে ফাইল ডাউনলোড করে সার্ভারের বাইরে রাখুন।

## সমস্যা হলে
- লগ: `DEPLOY_PATH/storage/logs/`
- মালিক পাসওয়ার্ড ভুলে গেলে (SSH): `OWNER_PASSWORD='নতুন-পাসওয়ার্ড' php artisan app:install --reset-password` (config cache থাকলেও কাজ করে)
- ব্যাকআপ ফেরানো: খালি ডাটাবেসে `php artisan migrate`, তারপর `gunzip -c backup-….sql.gz | mysql -u USER -p DBNAME`, তারপর `storage/app/private`-এর ছবি আলাদা কপি থেকে।
