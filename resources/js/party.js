// Actions on a customer or supplier, shared by the list and the ledger screen.
import { get, post } from './api';
import { isOwner, openForm } from './store';
import { money, today, uuid } from './util';

export async function payParty(party) {
    const customer = party.type === 'customer';
    const accounts = (await get('accounts')).filter((a) => a.active);
    const key = uuid();
    return openForm({
        title: customer ? `${party.name} থেকে আদায়` : `${party.name}-কে পেমেন্ট`,
        note: `${customer ? 'বকেয়া' : 'দেনা'}: ${money(party.balance)}`,
        fields: [
            { key: 'amount', label: 'টাকার পরিমাণ', type: 'money', required: true, min: 0.01 },
            { key: 'account_id', label: 'মাধ্যম', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
            { key: 'date', label: 'তারিখ', type: 'date', max: today() },
            { key: 'note', label: 'নোট' },
        ],
        model: { amount: party.balance > 0 ? party.balance : '', account_id: accounts[0]?.id, date: today() },
        ok: customer ? 'আদায় করুন' : 'পরিশোধ করুন',
        submit: (m) => post('payments', { ...m, uuid: key, party_id: party.id }),
    });
}

export function editParty(type, party) {
    return openForm({
        title: party ? 'তথ্য সম্পাদনা' : type === 'customer' ? 'নতুন কাস্টমার' : 'নতুন সাপ্লায়ার',
        fields: [
            { key: 'name', label: 'নাম', required: true },
            { key: 'mobile', label: 'মোবাইল', type: 'tel' },
            { key: 'address', label: 'ঠিকানা', wide: true },
            ...(isOwner() && type === 'customer' ? [{ key: 'credit_limit', label: 'বাকির সীমা (0 = সীমা নেই)', type: 'money', min: 0 }] : []),
            ...(isOwner() && !party ? [{ key: 'opening', label: type === 'customer' ? 'আগের বকেয়া (৳)' : 'আগের দেনা (৳)', type: 'money' }] : []),
            ...(type === 'customer' ? [{ key: 'promise_date', label: 'টাকা দেওয়ার কথা (তারিখ)', type: 'date' }] : []),
            { key: 'sms_enabled', label: 'SMS পাঠানো যাবে', type: 'checkbox' },
            ...(isOwner() && party ? [{ key: 'active', label: 'চালু', type: 'checkbox' }] : []),
            { key: 'allow_duplicate', label: 'একই নম্বর আরেকজনের থাকলেও রাখুন', type: 'checkbox', wide: true, show: (m) => !!m.mobile },
        ],
        model: party ? { ...party, allow_duplicate: false } : { sms_enabled: true, credit_limit: 0 },
        submit: (m) => post(party ? `parties/${party.id}` : 'parties', { ...m, type, promise_date: m.promise_date || null }),
    });
}
