# আর্কিটেকচার

## প্রযুক্তি
- Laravel 13 (PHP 8.3+), REST API, Sanctum লগইন
- MySQL / MariaDB
- Vue 3 + Vite, PWA; পরে Capacitor
- cPanel সাবডোমেন; সার্ভারে Node লাগে না
- PDF: mPDF (বাংলা যুক্তাক্ষর সহ); Excel: নিজস্ব XLSX writer; ইমপোর্ট: CSV

```
ব্রাউজার / ফোন (Vue) → HTTPS → Laravel API (লগইন, অনুমতি) → হিসাবের সার্ভিস → MySQL
                                        └→ কিউ (cron) → BulkSMSBD
```

## হিসাবের নিয়ম
- টাকা পয়সায়; পরিমাণ বস্তা/প্যাকেটে পূর্ণসংখ্যা, খোলা সার গ্রামে।
- প্রতিটি লেনদেন এক database transaction (READ COMMITTED); স্টক ও ব্যালান্সের সারি lock করে যাচাই; স্টক ঋণাত্মক হয় না।
- প্রতিটি লেখার অনুরোধে ইউনিক `uuid`; একই uuid দুবার এলে আগের ফলই ফেরত।
- গড় ক্রয়দর (সব গুদাম মিলিয়ে, প্রতি সাইজে)। বিক্রির সময়ের ক্রয়মূল্য বিলে জমা থাকে।
- কোনো লেনদেন মোছা হয় না; কারণ লিখে বাতিল করলে উল্টো এন্ট্রি হয়।
- স্টক, পার্টি ও অ্যাকাউন্ট ব্যালান্স লেজার সারি থেকে মেলানো যায়।
- সময় Asia/Dhaka।

## টেবিল (এক ইনস্টলেশনে এক দোকান)
| অংশ | টেবিল |
| --- | --- |
| লোক ও সেটিংস | users, personal_access_tokens, settings, warehouses, user_warehouse |
| পণ্য ও স্টক | products, variants, stocks, stock_moves, transfers, transfer_items, stock_ops |
| বিক্রি ও কেনা | sales, sale_items, sale_returns, sale_return_items, held_carts, purchases, purchase_items, purchase_returns |
| টাকা | parties, party_entries, accounts, account_entries, payments, expenses, money_moves, day_closings |
| অন্য | sms_logs, audit_logs, cache |

## কোড
`app/Services/Ledger.php` (স্টক ও টাকার সব লেখা), `app/Services/Reports.php`, `app/Services/Sms.php`, `app/Http/Controllers/Api/`, `resources/js/pages/`। API রুট `routes/api.php`।

## SMS
BulkSMSBD: পাঠানো `/api/smsapi`, ব্যালান্স `/api/getBalanceApi` ([wrapper README](https://packagist.org/packages/munshiprodip/bulksmsbd-laravel))। নম্বর 880 সহ। প্যারামিটার ও রেসপন্স কোড দোকানের BulkSMSBD অ্যাকাউন্টের API পাতার সাথে মিলিয়ে পরীক্ষামূলক SMS দিয়ে যাচাই করতে হবে।

## নিরাপত্তা
HTTPS, পাসওয়ার্ড hash, লগইনে চেষ্টার সীমা, সার্ভারে অনুমতি ও গুদাম যাচাই, CSP, SMS API key এনক্রিপ্ট, আপলোড করা ছবি public ফোল্ডারের বাইরে, রাতের ব্যাকআপ।

## ডিপ্লয়
[DEPLOY.md](DEPLOY.md) দেখুন।
