import { useSyncExternalStore } from 'react';

export const state = { token: '', user: null, app: { shop_name: 'সার খাতা', sms_enabled: false, permissions: {} }, warehouse: 0, toast: null, dialog: null, ready: false, offline: false };
let version = 0;
const listeners = new Set();

export function set(patch) {
  Object.assign(state, patch);
  version++;
  listeners.forEach((l) => l());
}
const subscribe = (l) => {
  listeners.add(l);
  return () => listeners.delete(l);
};
export function useStore() {
  useSyncExternalStore(subscribe, () => version, () => version);
  return state;
}

export const can = (p) => !!state.user?.permissions.includes(p);
export const isOwner = () => state.user?.role === 'owner';

let timer;
export function toast(text, bad = false) {
  clearTimeout(timer);
  set({ toast: { text, bad } });
  timer = setTimeout(() => set({ toast: null }), bad ? 5000 : 2800);
}

/** One reusable form popup: fields, a starting model and what to do on save. */
export function openForm({ title, fields = [], model = {}, submit, ok = 'সেভ করুন', note = '', danger = false }) {
  return new Promise((resolve) => {
    state.dialog?.resolve(false);
    set({ dialog: { id: Date.now(), title, fields, model: { ...model }, submit, ok, note, danger, resolve } });
  });
}
export const confirmAction = (title, note, ok = 'হ্যাঁ, করুন', danger = true) => openForm({ title, note, ok, danger, submit: async () => true });
