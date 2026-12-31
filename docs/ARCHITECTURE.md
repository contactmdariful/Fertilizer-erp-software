# আর্কিটেকচার

## প্রযুক্তি
- Laravel 13 (PHP 8.3+), REST API, Sanctum লগইন
- MySQL / MariaDB
- Vue 3 + Vite, PWA; পরে Capacitor
- cPanel সাবডোমেন; সার্ভারে Node লাগে না

```
ব্রাউজার / ফোন (Vue) → HTTPS → Laravel API (লগইন, অনুমতি) → হিসাবের সার্ভিস → MySQL
                                        └→ কিউ (cron) → BulkSMSBD
```

## হিসাবের নিয়ম
- টাকা পয়সায়, ওজন গ্রামে, পূর্ণসংখ্যা।
- প্রতিটি লেনদেন এক database transaction; স্টক সারি lock করে যাচাই।
- প্রতিটি লেখার অনুরোধে ইউনিক `client_uuid`; একই uuid দুবার এলে আগের ফলই ফেরত।
- গড় ক্রয়দর (সব গুদাম মিলিয়ে, প্রতি সাইজে) = (আগের মূল্য + নতুন চালান ও খরচ) / (আগের + নতুন পরিমাণ)। বিক্রির সময়ের দর বিলে জমা থাকে।
- স্টক, পার্টি ব্যালান্স ও অ্যাকাউন্ট ব্যালান্স লেজার সারি থেকে মেলানো যায়।
- সময় Asia/Dhaka।

## টেবিল
| অংশ | টেবিল |
| --- | --- |
| দোকান ও লোক | businesses, users, permissions, warehouses, user_warehouse |
| পণ্য ও স্টক | products, variants, stocks, stock_movements, transfers, transfer_items, repacks, adjustments |
| বিক্রি | customers, sales, sale_items, sale_returns, sale_return_items, held_carts |
| কেনা | suppliers, purchases, purchase_items, purchase_returns, purchase_return_items |
| টাকা | accounts, account_entries, payments, payment_allocations, expenses, expense_categories, day_closings |
| SMS ও অন্য | sms_settings, sms_events, sms_logs, attachments, audit_logs |

সব টেবিলে `business_id`।

## API
`/api/auth`, `/api/me`, `/api/staff`, `/api/products`, `/api/warehouses`, `/api/stock`, `/api/transfers`, `/api/customers`, `/api/suppliers`, `/api/sales`, `/api/sale-returns`, `/api/purchases`, `/api/payments`, `/api/expenses`, `/api/accounts`, `/api/dashboard`, `/api/reports/{name}?format=json|pdf|xlsx`, `/api/sms`

## SMS
Sender ID ও API key দিয়ে BulkSMSBD; পাঠানো `/api/smsapi`, ব্যালান্স `/api/getBalanceApi` ([wrapper README](https://packagist.org/packages/munshiprodip/bulksmsbd-laravel))। নম্বর 880 সহ। প্যারামিটার, রেসপন্স কোড ও IP whitelist সেটিং কোড লেখার সময় দোকানের BulkSMSBD অ্যাকাউন্টের API পাতার সাথে মিলিয়ে নিতে হবে।

## নিরাপত্তা
HTTPS, পাসওয়ার্ড hash, লগইনে চেষ্টার সীমা, সার্ভারে অনুমতি যাচাই, API key এনক্রিপ্ট, রাতের ব্যাকআপ ও সার্ভারের বাইরে কপি, রিস্টোর পরীক্ষা।

## ডিপ্লয়
`main`-এ push → GitHub Actions: টেস্ট → Vue বিল্ড → SSH দিয়ে cPanel → migrate। টেস্ট ফেল করলে ডিপ্লয় হবে না। ডিপ্লয় শুধু `main` থেকে; fork-এর pull request secret পায় না।

Actions secrets: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_KEY`, `APP_URL`, `OWNER_MOBILE`, `OWNER_PASSWORD`
