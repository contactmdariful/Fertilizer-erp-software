import { createRouter, createWebHistory } from 'vue-router';
import { get } from './api';
import { can, isOwner, state } from './store';

const page = (name) => () => import(`./pages/${name}.vue`);

/** The menu is also the list of screens: [path, label, page, permission test, props] */
const any = (...p) => () => p.some(can);
const owner = () => isOwner();
const smsOn = () => isOwner() && state.app.sms_enabled;

export const menu = [
    { label: 'ড্যাশবোর্ড', items: [['/', 'ড্যাশবোর্ড', 'Dashboard']] },
    { label: 'বিক্রি', items: [
        ['/pos', 'POS', 'Pos', any('sell')],
        ['/sales', 'বিক্রির তালিকা', 'Sales'],
        ['/held', 'হোল্ড করা বিল', 'Held', any('sell')],
        ['/sale-returns', 'বিক্রি ফেরত', 'SaleReturns'],
    ] },
    { label: 'কেনা', items: [
        ['/purchase', 'নতুন কেনা', 'Purchase', any('purchase')],
        ['/purchases', 'কেনার তালিকা', 'Purchases', any('purchase', 'reports')],
        ['/purchase-returns', 'কেনা ফেরত', 'PurchaseReturns', any('purchase', 'reports')],
    ] },
    { label: 'স্টক', items: [
        ['/stock', 'বর্তমান স্টক', 'Stock'],
        ['/transfers', 'স্থানান্তর', 'Transfers', any('stock', 'reports')],
        ['/repack', 'বস্তা ভাঙা ও প্যাকিং', 'StockOps', any('stock'), { kind: 'repack' }],
        ['/adjust', 'সমন্বয়', 'StockOps', any('stock'), { kind: 'adjust' }],
        ['/warehouses', 'গুদাম', 'Warehouses', owner],
    ] },
    { label: 'পণ্য', items: [['/products', 'পণ্য ও দাম', 'Products', owner]] },
    { label: 'কাস্টমার ও সাপ্লায়ার', items: [
        ['/customers', 'কাস্টমার', 'Parties', any('sell', 'money', 'reports'), { type: 'customer' }],
        ['/suppliers', 'সাপ্লায়ার', 'Parties', any('purchase', 'money', 'reports'), { type: 'supplier' }],
    ] },
    { label: 'বকেয়া ও দেনা', items: [
        ['/dues', 'কাস্টমারের বকেয়া', 'Parties', any('sell', 'money', 'reports'), { type: 'customer', due: true }],
        ['/payables', 'সাপ্লায়ারের দেনা', 'Parties', any('purchase', 'money', 'reports'), { type: 'supplier', due: true }],
        ['/collections', 'আদায়', 'Payments', any('sell', 'money'), { type: 'customer' }],
        ['/payments', 'পেমেন্ট', 'Payments', any('money'), { type: 'supplier' }],
    ] },
    { label: 'হিসাব', items: [
        ['/accounts', 'ক্যাশ-বিকাশ-ব্যাংক', 'Accounts', any('money', 'reports')],
        ['/expenses', 'খরচ', 'Expenses', any('money', 'reports')],
        ['/closing', 'দিন বন্ধ', 'Closing', any('money')],
    ] },
    { label: 'রিপোর্ট', items: [['/reports', 'রিপোর্ট', 'Reports', any('reports')]] },
    { label: 'SMS', items: [
        ['/sms', 'SMS পাঠান', 'SmsSend', smsOn],
        ['/sms/log', 'পাঠানোর ইতিহাস', 'SmsLog', smsOn],
        ['/sms/settings', 'API ও নিয়ম', 'SmsSettings', owner],
    ] },
    { label: 'স্টাফ', items: [
        ['/staff', 'স্টাফ ও অনুমতি', 'Staff', owner],
        ['/activity', 'কার্যকলাপ', 'Activity', owner],
    ] },
    { label: 'সেটিংস', items: [
        ['/settings', 'দোকান ও মেমো', 'Settings', owner],
        ['/backup', 'ব্যাকআপ ও ইমপোর্ট', 'Backup', owner],
    ] },
    { label: 'আমার প্রোফাইল', items: [['/profile', 'আমার প্রোফাইল', 'Profile']] },
];

const routes = menu.flatMap((group) =>
    group.items.map(([path, label, name, allowed, props]) => ({ path, component: page(name), props: props || {}, meta: { title: label, allowed } })),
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
