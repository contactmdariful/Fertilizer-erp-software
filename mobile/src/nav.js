// Every screen reachable from the menu, grouped like the web app, with who may see it.
import { can, isOwner, state } from './store';

const any = (...p) => () => p.some(can);
const owner = () => isOwner();
const smsOn = () => isOwner() && state.app.sms_enabled;

/** [label, icon, screen, params, allowed] */
export const MENU = [
  ['বিক্রি', [
    ['নতুন বিক্রি', 'cart-plus', 'Sell', null, any('sell')],
    ['বিক্রির তালিকা', 'format-list-bulleted', 'Sales'],
    ['হোল্ড করা বিল', 'pause-circle-outline', 'Held', null, any('sell')],
    ['বিক্রি ফেরত', 'keyboard-return', 'SaleReturns'],
  ]],
  ['কেনা', [
    ['নতুন কেনা', 'truck-plus-outline', 'Purchase', null, any('purchase')],
    ['কেনার তালিকা', 'clipboard-list-outline', 'Purchases', null, any('purchase', 'reports')],
    ['কেনা ফেরত', 'truck-remove-outline', 'PurchaseReturns', null, any('purchase', 'reports')],
  ]],
  ['স্টক ও পণ্য', [
    ['বর্তমান স্টক', 'package-variant-closed', 'Stock'],
    ['স্থানান্তর', 'swap-horizontal', 'Transfers', null, any('stock', 'reports')],
    ['বস্তা ভাঙা ও প্যাকিং', 'call-split', 'StockOps', { kind: 'repack' }, any('stock')],
    ['সমন্বয়', 'tune-variant', 'StockOps', { kind: 'adjust' }, any('stock')],
    ['পণ্য ও দাম', 'tag-outline', 'Products', null, owner],
  ]],
  ['কাস্টমার ও বকেয়া', [
    ['কাস্টমার', 'account-group-outline', 'Parties', { type: 'customer' }, any('sell', 'money', 'reports')],
    ['সাপ্লায়ার', 'truck-outline', 'Parties', { type: 'supplier' }, any('purchase', 'money', 'reports')],
    ['টাকা আদায়', 'cash-plus', 'Payments', { type: 'customer' }, any('sell', 'money')],
    ['সাপ্লায়ার পেমেন্ট', 'cash-minus', 'Payments', { type: 'supplier' }, any('money')],
  ]],
  ['হিসাব', [
    ['ক্যাশ-বিকাশ-ব্যাংক', 'wallet-outline', 'Accounts', null, any('money', 'reports')],
    ['খরচ', 'receipt-text-outline', 'Expenses', null, any('money', 'reports')],
    ['দিন বন্ধ', 'lock-check-outline', 'Closing', null, any('money')],
    ['রিপোর্ট', 'chart-bar', 'Reports', null, any('reports')],
  ]],
];

export const SETTINGS = [
  ['দোকান', [
    ['দোকানের তথ্য', 'store-outline', 'Shop', { section: 'shop' }, owner],
    ['মেমো ও প্রিন্ট', 'printer-outline', 'Shop', { section: 'memo' }, owner],
    ['গুদাম', 'warehouse', 'Warehouses', null, owner],
    ['লক্ষ্য ও সতর্কতা', 'target', 'Targets', null, owner],
  ]],
  ['স্টাফ ও নিরাপত্তা', [
    ['স্টাফ ও অনুমতি', 'badge-account-outline', 'Staff', null, owner],
    ['স্টাফের কাজের হিসাব', 'history', 'Activity', null, owner],
    ['আমার প্রোফাইল', 'account-circle-outline', 'Profile'],
    ['ব্যাকআপ ও ইমপোর্ট', 'database-outline', 'Backup', null, owner],
  ]],
  ['SMS', [
    ['SMS সংযোগ (API)', 'api', 'SmsApi', null, owner],
    ['SMS কখন যাবে', 'bell-cog-outline', 'SmsRules', null, owner],
    ['SMS পাঠান', 'send-outline', 'SmsSend', null, smsOn],
    ['SMS ইতিহাস', 'message-text-clock-outline', 'SmsLog', null, smsOn],
  ]],
];

export const visible = (groups) => groups.map(([title, items]) => [title, items.filter((i) => !i[4] || i[4]())]).filter(([, items]) => items.length);
