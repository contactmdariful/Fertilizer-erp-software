import { setToken, state, toast } from './store';

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
        this.handled = true;
    }
}

async function request(method, url, body, { quiet = false, blob = false } = {}) {
    const headers = { Accept: 'application/json' };
    if (state.token) headers.Authorization = `Bearer ${state.token}`;
    if (body && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }
    state.busy++;
    try {
        let res;
        try {
            res = await fetch(`/api/${url}`, { method, headers, body });
        } catch {
            throw new ApiError('ইন্টারনেট সংযোগ নেই। আবার চেষ্টা করুন।', 0);
        }
        if (res.ok) return blob ? res.blob() : res.json();
        const data = await res.json().catch(() => ({}));
        if (res.status === 401 && url !== 'login') {
            setToken('');
            location.assign('/login');
        }
        if (res.status === 403 && data.code === 'change_password' && location.pathname !== '/profile') location.assign('/profile');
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
        state.busy--;
    }
}

const query = (params = {}) => {
    const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false));
    return q.toString() ? `?${q}` : '';
};

export const get = (url, params, opts) => request('GET', url + query(params), null, opts);
export const post = (url, body = {}, opts) => request('POST', url, body, opts);
export const del = (url) => request('DELETE', url);

/** Files need the login token, so fetch them and hand the browser a local copy. */
export async function download(url, name, params) {
    const blob = await request('GET', url + query(params), null, { blob: true });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 10000);
}

export const fetchBlob = (url, params) => request('GET', url + query(params), null, { blob: true });

export function formData(model) {
    const f = new FormData();
    const add = (key, value) => {
        if (value === null || value === undefined || value === '') return;
        if (Array.isArray(value)) value.forEach((v, i) => add(`${key}[${i}]`, v));
        else if (value instanceof File) f.append(key, value);
        else if (typeof value === 'object') Object.entries(value).forEach(([k, v]) => add(`${key}[${k}]`, v));
        else f.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : value);
    };
    Object.entries(model).forEach(([k, v]) => add(k, v));
    return f;
}
