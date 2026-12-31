import { secret, saveAndShare } from './device';
import { set, state, toast } from './store';

export const SERVER = (process.env.EXPO_PUBLIC_API_URL || 'https://erp.qafely.com').replace(/\/+$/, '');

export class ApiError extends Error {
  constructor(message, status, errors = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.handled = true;
  }
}

export async function setToken(token) {
  state.token = token;
  await secret.set('token', token);
}
export function signOut() {
  setToken('');
  set({ user: null, dialog: null });
}

export const authHeaders = () => ({ Accept: 'application/json', ...(state.token ? { Authorization: `Bearer ${state.token}` } : {}) });

const query = (params = {}) => {
  const parts = Object.entries(params)
    .filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false)
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`);
  return parts.length ? `?${parts.join('&')}` : '';
};
export const url = (path, params) => `${SERVER}/api/${path}${query(params)}`;

async function request(method, path, body, { quiet = false, params } = {}) {
  const headers = authHeaders();
  const form = body && typeof FormData !== 'undefined' && body instanceof FormData;
  if (body && !form) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(body);
  }
  const abort = new AbortController();
  const slow = setTimeout(() => abort.abort(), form ? 90000 : 30000);
  try {
    let res;
    try {
      res = await fetch(url(path, params), { method, headers, body, signal: abort.signal });
    } catch {
      throw new ApiError('ইন্টারনেট সংযোগ নেই বা সার্ভার সাড়া দিচ্ছে না। আবার চেষ্টা করুন।', 0);
    }
    if (res.ok) return await res.json().catch(() => ({}));
    const data = await res.json().catch(() => ({}));
    if (res.status === 401 && path !== 'login') {
      signOut();
      throw new ApiError('আবার লগইন করুন', 401);
    }
    if (res.status === 403 && data.code === 'change_password' && state.user) set({ user: { ...state.user, must_change_password: true } });
    const first = data.errors ? Object.values(data.errors)[0][0] : null;
    const message =
      first ||
      (res.status === 429 ? 'অনেক দ্রুত অনুরোধ হচ্ছে, একটু পরে চেষ্টা করুন' : res.status >= 500 ? 'সার্ভারে সমস্যা হয়েছে। আবার চেষ্টা করুন।' : data.message) ||
      'কাজটি করা যায়নি';
    throw new ApiError(message, res.status, data.errors);
  } catch (error) {
    if (!quiet) toast(error.message, true);
    throw error;
  } finally {
    clearTimeout(slow);
  }
}

export const get = (path, params, opts) => request('GET', path, null, { ...opts, params });
export const post = (path, body = {}, opts) => request('POST', path, body, opts);
export const del = (path, opts) => request('DELETE', path, null, opts);

export async function download(path, name, params) {
  toast('ফাইল নামানো হচ্ছে…');
  try {
    await saveAndShare(url(path, params), name, authHeaders());
  } catch {
    toast('ফাইলটি নামানো গেল না', true);
  }
}

export function formData(model) {
  const f = new FormData();
  const add = (key, value) => {
    if (value === null || value === undefined || value === '') return;
    if (Array.isArray(value)) value.forEach((v, i) => add(`${key}[${i}]`, v));
    else if (typeof Blob !== 'undefined' && value instanceof Blob) f.append(key, value);
    else if (typeof value === 'object' && typeof value.bytes === 'function') f.append(key, value);
    else if (typeof value === 'object') Object.entries(value).forEach(([k, v]) => add(`${key}[${k}]`, v));
    else f.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
  };
  Object.entries(model).forEach(([k, v]) => add(k, v));
  return f;
}

export async function loadMe(opts) {
  const res = await get('me', {}, opts);
  const warehouse = res.user.warehouse_ids.includes(state.warehouse) ? state.warehouse : res.user.warehouse_ids[0] || 0;
  set({ user: res.user, app: res.app, warehouse });
}
