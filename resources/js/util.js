const number = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 });
const precise = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 3 });

export const money = (v) => (v === null || v === undefined || v === '' ? '' : `${Number(v) < 0 ? '-' : ''}৳${number.format(Math.abs(v))}`);
export const qty = (v) => (v === null || v === undefined || v === '' ? '' : precise.format(v));
export const unit = (kind) => (kind === 'loose' ? 'কেজি' : 'টি');
export const round = (v, d = 2) => Math.round((Number(v) || 0) * 10 ** d) / 10 ** d;

export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date());
export const monthStart = () => today().slice(0, 8) + '01';
export const daysAgo = (n) => new Date(Date.parse(today()) - n * 86400000).toISOString().slice(0, 10);
export const date = (v) => (v && /^\d{4}-\d{2}-\d{2}/.test(v) ? v.slice(0, 10).split('-').reverse().join('/') : v || '');

export const uuid = () =>
    crypto.randomUUID?.() ??
    '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));

/** Short form for chart labels and targets: 5000000 → ৳50 লাখ */
export function shortMoney(n) {
    const v = Math.abs(Number(n) || 0);
    const sign = n < 0 ? '-' : '';
    if (v >= 1e7) return `${sign}৳${round(v / 1e7, 2)} কোটি`;
    if (v >= 1e5) return `${sign}৳${round(v / 1e5, 2)} লাখ`;
    return money(n);
}
