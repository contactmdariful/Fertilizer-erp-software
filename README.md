# সার খাতা (Fertilizer ERP + POS)

সার ডিলারের দোকানের জন্য বিক্রি (POS), কেনা, গুদামভিত্তিক স্টক, বকেয়া-দেনা, ক্যাশ-বিকাশ-ব্যাংক, রিপোর্ট (PDF/Excel), স্টাফ অনুমতি ও SMS। মোবাইল ও কম্পিউটার দুটোতেই চলে।

| ডকুমেন্ট | কী আছে |
| --- | --- |
| [docs/DEPLOY.md](docs/DEPLOY.md) | cPanel-এ বসানোর ধাপ |
| [docs/GUIDE.md](docs/GUIDE.md) | প্রথম দিনের সেটআপ ও দৈনিক ব্যবহার |
| [docs/PRD.md](docs/PRD.md) | মডিউল, ইউজার ফ্লো, অনুমতি, গ্রহণের শর্ত |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | প্রযুক্তি, হিসাবের নিয়ম, ডাটাবেস, নিরাপত্তা |

## নিজের কম্পিউটারে চালানো

PHP 8.3+, Composer, Node 22, MySQL/MariaDB লাগবে।

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate   # .env-এ ডাটাবেস ও OWNER_* দিন
php artisan migrate && php artisan app:install
php artisan serve
php artisan test
```

> এই রিপোতে কোনো পাসওয়ার্ড, key, সার্ভারের ঠিকানা বা দোকানের আসল ডাটা রাখা যাবে না।

## অ্যান্ড্রয়েড অ্যাপ (`mobile/`)

Expo / React Native দিয়ে বানানো আলাদা অ্যাপ (ওয়েবভিউ নয়)। একই সার্ভারের API ব্যবহার করে, তাই ইন্টারনেট লাগে, আর ওয়েবের একই মোবাইল নম্বর ও পাসওয়ার্ডে লগইন হয়।

APK বানাতে: GitHub → Actions → **android-app** → Run workflow। আগে একটি অ্যান্ড্রয়েড এমুলেটরে ডেমো ডাটা দিয়ে পরীক্ষা হয়, তারপর স্বাক্ষরিত APK `sar-khata-apk` নামে পাওয়া যায়। স্বাক্ষরের key প্রথমবার তৈরি হয়ে হোস্টিং অ্যাকাউন্টের `~/apps/android-signing` ফোল্ডারে থাকে। এই ফোল্ডার মুছবেন না, মুছলে পুরনো অ্যাপের উপর আপডেট ইনস্টল হবে না।
