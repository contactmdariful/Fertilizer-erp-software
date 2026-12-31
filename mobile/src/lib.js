// Formatting and small helpers, matching the web app.
const group = (n, decimals) => {
  let [whole, fraction = ''] = Math.abs(Number(n) || 0).toFixed(decimals).split('.');
  fraction = fraction.replace(/0+$/, '');
  const last = whole.slice(-3);
  const rest = whole.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
  return (rest ? `${rest},${last}` : last) + (fraction ? `.${fraction}` : '');
};
const empty = (v) => v === null || v === undefined || v === '';

export const money = (v) => (empty(v) ? '' : `${Number(v) < 0 ? '-' : ''}৳${group(v, 2)}`);
export const qty = (v) => (empty(v) ? '' : `${Number(v) < 0 ? '-' : ''}${group(v, 3)}`);
export const unit = (kind) => (kind === 'loose' ? 'কেজি' : 'টি');
export const round = (v, d = 2) => Math.round((Number(v) || 0) * 10 ** d) / 10 ** d;
/** Accept Bangla digits and commas typed on the keyboard. */
export const num = (v) => Number(latin(v)) || 0;
export const latin = (v) => String(v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '');

const dhaka = (ms = Date.now()) => new Date(ms + 6 * 3600000).toISOString();
export const today = () => dhaka().slice(0, 10);
export const monthStart = () => `${today().slice(0, 8)}01`;
export const daysAgo = (n) => dhaka(Date.now() - n * 86400000).slice(0, 10);
export const date = (v) => (v && /^\d{4}-\d{2}-\d{2}/.test(v) ? v.slice(0, 10).split('-').reverse().join('/') : v || '');
/** Server times: "2026-01-02 15:04:05" is Dhaka time, ISO strings carry their own zone. */
export const dateTime = (v) => {
  if (!v) return '—';
  const text = String(v).includes('T') ? dhaka(Date.parse(v)).replace('T', ' ') : String(v);
  return `${date(text)} ${text.slice(11, 16)}`;
};

export const uuid = () =>
  'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 3) | 8).toString(16);
  });

export function shortMoney(n) {
  const v = Math.abs(Number(n) || 0);
  const sign = n < 0 ? '-' : '';
  if (v >= 1e7) return `${sign}৳${round(v / 1e7, 2)} কোটি`;
  if (v >= 1e5) return `${sign}৳${round(v / 1e5, 2)} লাখ`;
  return money(n);
}
