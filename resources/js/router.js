import { createRouter, createWebHistory } from 'vue-router';
import { get } from './api';
import { can, isOwner, state } from './store';

const page = (name) => () => import(`./pages/${name}.vue`);

const any = (...p) => () => p.some(can);
const owner = () => isOwner();
const smsOn = () => isOwner() && state.app.sms_enabled;

/** Each entry: [path, label, page, permission test, props, icon] */
export const menu = [
    { label: 'ড্যাশবোর্ড', icon: 'home', items: [['/', 'ড্যাশবোর্ড', 'Dashboard', null, null, 'home']] },
    { label: 'বিক্রি', icon: 'sale', items: [
        ['/pos', 'নতুন বিক্রি (POS)', 'Pos', any('sell'), null, 'pos'],
        ['/sales', 'বিক্রির তালিকা', 'Sales', null, null, 'list'],
        ['/held', 'হোল্ড করা বিল', 'Held', any('sell'), null, 'hold'],
        ['/sale-returns', 'বিক্রি ফেরত', 'SaleReturns', null, null, 'back'],
    ] },
    { label: 'কেনা', icon: 'buy', items: [
        ['/purchase', 'নতুন কেনা', 'Purchase', any('purchase'), null, 'plus'],
        ['/purchases', 'কেনার তালিকা', 'Purchases', any('purchase', 'reports'), null, 'list'],
        ['/purchase-returns', 'কেনা ফেরত', 'PurchaseReturns', any('purchase', 'reports'), null, 'back'],
    ] },
    { label: 'স্টক', icon: 'box', items: [
        ['/stock', 'বর্তমান স্টক', 'Stock', null, null, 'box'],
        ['/transfers', 'স্থানান্তর', 'Transfers', any('stock', 'reports'), null, 'swap'],
        ['/repack', 'বস্তা ভাঙা ও প্যাকিং', 'StockOps', any('stock'), { kind: 'repack' }, 'split'],
        ['/adjust', 'সমন্বয়', 'StockOps', any('stock'), { kind: 'adjust' }, 'tune'],
    ] },
    { label: 'পণ্য', icon: 'tag', items: [['/products', 'পণ্য ও দাম', 'Products', owner, null, 'tag']] },
    { label: 'কাস্টমার ও সাপ্লায়ার', icon: 'users', items: [
        ['/customers', 'কাস্টমার', 'Parties', any('sell', 'money', 'reports'), { type: 'customer' }, 'users'],
        ['/suppliers', 'সাপ্লায়ার', 'Parties', any('purchase', 'money', 'reports'), { type: 'supplier' }, 'truck'],
    ] },
    { label: 'বকেয়া ও দেনা', icon: 'clock', items: [
        ['/dues', 'কাস্টমারের বকেয়া', 'Parties', any('sell', 'money', 'reports'), { type: 'customer', due: true }, 'clock'],
        ['/payables', 'সাপ্লায়ারের দেনা', 'Parties', any('purchase', 'money', 'reports'), { type: 'supplier', due: true }, 'truck'],
        ['/collections', 'টাকা আদায়', 'Payments', any('sell', 'money'), { type: 'customer' }, 'down'],
        ['/payments', 'সাপ্লায়ার পেমেন্ট', 'Payments', any('money'), { type: 'supplier' }, 'up'],
    ] },
    { label: 'হিসাব', icon: 'wallet', items: [
        ['/accounts', 'ক্যাশ-বিকাশ-ব্যাংক', 'Accounts', any('money', 'reports'), null, 'wallet'],
        ['/expenses', 'খরচ', 'Expenses', any('money', 'reports'), null, 'coin'],
        ['/closing', 'দিন বন্ধ', 'Closing', any('money'), null, 'lock'],
    ] },
    { label: 'রিপোর্ট', icon: 'chart', items: [
        ['/reports/sales', 'বিক্রি রিপোর্ট', 'Reports', any('reports'), { only: ['বিক্রি'] }, 'sale'],
        ['/reports/purchase', 'কেনা রিপোর্ট', 'Reports', any('reports'), { only: ['কেনা'] }, 'buy'],
        ['/reports/stock', 'স্টক রিপোর্ট', 'Reports', any('reports'), { only: ['স্টক'] }, 'box'],
        ['/reports/profit', 'লাভ-ক্ষতি', 'Reports', () => can('reports') && can('view_cost'), { only: ['লাভ-ক্ষতি'] }, 'trend'],
        ['/reports/dues', 'বকেয়া ও দেনা', 'Reports', any('reports'), { only: ['বকেয়া', 'দেনা'] }, 'clock'],
        ['/reports', 'সব রিপোর্ট', 'Reports', any('reports'), null, 'pie'],
    ] },
    { label: 'সেটিংস', icon: 'gear', items: [
        ['/settings', 'সব সেটিংস', 'SettingsHub', null, null, 'gear'],
        ['/settings/shop', 'দোকানের তথ্য', 'Settings', owner, { section: 'shop' }, 'store'],
        ['/settings/memo', 'মেমো ও প্রিন্ট', 'Settings', owner, { section: 'memo' }, 'print'],
        ['/warehouses', 'গুদাম', 'Warehouses', owner, null, 'box'],
        ['/staff', 'স্টাফ ও অনুমতি', 'Staff', owner, null, 'badge'],
        ['/activity', 'স্টাফের কাজের হিসাব', 'Activity', owner, null, 'pulse'],
        ['/sms/settings', 'SMS API', 'SmsSettings', owner, { section: 'api' }, 'gear'],
        ['/sms/rules', 'SMS কখন যাবে', 'SmsSettings', owner, { section: 'rules' }, 'bell'],
        ['/sms', 'SMS পাঠান', 'SmsSend', smsOn, null, 'sms'],
        ['/sms/log', 'SMS ইতিহাস', 'SmsLog', smsOn, null, 'list'],
        ['/settings/alerts', 'লক্ষ্য ও সতর্কতা', 'Alerts', owner, null, 'bell'],
        ['/backup', 'ব্যাকআপ ও ইমপোর্ট', 'Backup', owner, null, 'db'],
        ['/profile', 'আমার প্রোফাইল', 'Profile', null, null, 'user'],
    ] },
];

const subtitles = {
    '/pos': '1 থেকে 4 পর্যন্ত ক্রমে পূরণ করুন',
    '/purchase': '1 থেকে 4 পর্যন্ত ক্রমে পূরণ করুন',
    '/settings': 'দোকান, স্টাফ, SMS ও নিরাপত্তা এক জায়গায়',
};

const routes = menu.flatMap((group) =>
    group.items.map(([path, label, name, allowed, props]) => ({ path, component: page(name), props: props || {}, meta: { title: label, allowed, sub: subtitles[path] } })),
);

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        ...routes,
        { path: '/login', component: page('Login'), meta: { public: true } },
        { path: '/memo/:id', component: page('Memo'), meta: { title: 'মেমো' }, props: true },
        { path: '/party/:id', component: page('PartyView'), meta: { title: 'লেজার' }, props: true },
        { path: '/:rest(.*)', redirect: '/' },
    ],
});

export async function loadMe() {
    const res = await get('me');
    state.user = res.user;
    state.app = res.app;
    if (!state.user.warehouse_ids.includes(state.warehouse)) state.warehouse = state.user.warehouse_ids[0] || 0;
}

router.beforeEach(async (to) => {
    if (to.meta.public) return true;
    if (!state.token) return { path: '/login', query: { next: to.fullPath } };
    if (!state.user) {
        try {
            await loadMe();
        } catch {
            if (!state.token) return '/login';
            return true; // offline: the shell shows a retry
        }
    }
    if (state.user.must_change_password && to.path !== '/profile') return '/profile';
    if (to.meta.allowed && !to.meta.allowed()) return '/';
    return true;
});
