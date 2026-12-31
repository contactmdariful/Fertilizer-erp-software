import { reactive } from 'vue';

export const state = reactive({
    token: localStorage.getItem('token') || '',
    user: null,
    app: { shop_name: 'সার খাতা', sms_enabled: false, permissions: {} },
    busy: 0,
    toast: null,
    dialog: null,
    warehouse: Number(localStorage.getItem('warehouse') || 0),
});

export const can = (p) => !!state.user?.permissions.includes(p);
export const isOwner = () => state.user?.role === 'owner';

export function setToken(token) {
    state.token = token;
    token ? localStorage.setItem('token', token) : localStorage.removeItem('token');
}

let timer;
export function toast(text, bad = false) {
    state.toast = { text, bad };
    clearTimeout(timer);
    timer = setTimeout(() => (state.toast = null), bad ? 6000 : 3000);
}

/** One reusable form popup: fields, a starting model and what to do on save. */
export function openForm({ title, fields = [], model = {}, submit, ok = 'সেভ করুন', note = '', danger = false }) {
    return new Promise((resolve) => {
        state.dialog = { title, fields, model: reactive({ ...model }), submit, ok, note, danger, resolve };
    });
}

export const confirmAction = (title, note, ok = 'হ্যাঁ, করুন', danger = true) => openForm({ title, note, ok, danger, submit: async () => true });
