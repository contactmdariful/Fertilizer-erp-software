<script setup>
import { computed, onMounted, ref } from 'vue';
import { get, post } from '../api';
import Paged from '../components/Paged.vue';
import { can, isOwner, openForm } from '../store';
import { money, uuid } from '../util';

const accounts = ref([]);
const selected = ref(null);
const moves = ref(null);
const ledger = ref(null);
const load = async () => (accounts.value = await get('accounts'));
onMounted(load);
const total = computed(() => accounts.value.reduce((s, a) => s + (a.balance || 0), 0));

async function edit(a) {
    const done = await openForm({
        title: a ? 'অ্যাকাউন্ট সম্পাদনা' : 'নতুন অ্যাকাউন্ট',
        fields: [
            { key: 'name', label: 'নাম', required: true },
            { key: 'type', label: 'ধরন', type: 'select', options: [{ value: 'cash', label: 'ক্যাশ' }, { value: 'bkash', label: 'বিকাশ' }, { value: 'nagad', label: 'নগদ' }, { value: 'bank', label: 'ব্যাংক' }] },
            ...(a ? [{ key: 'active', label: 'চালু', type: 'checkbox' }] : [{ key: 'opening', label: 'শুরুর ব্যালান্স (৳)', type: 'money' }]),
        ],
        model: a ? { name: a.name, type: a.type, active: a.active } : { type: 'cash' },
        submit: (m) => post(a ? `accounts/${a.id}` : 'accounts', m),
    });
    if (done) load();
}

async function move(type) {
    const options = accounts.value.filter((a) => a.active).map((a) => ({ value: a.id, label: `${a.name} (${money(a.balance)})` }));
    const key = uuid();
    const done = await openForm({
        title: { transfer: 'টাকা স্থানান্তর', deposit: 'মালিকের টাকা জমা', withdraw: 'মালিকের উত্তোলন' }[type],
        note: type === 'transfer' ? '' : 'এটি লাভ-ক্ষতিতে ধরা হয় না।',
        fields: [
            ...(type !== 'deposit' ? [{ key: 'from_account_id', label: 'কোথা থেকে', type: 'select', options }] : []),
            ...(type !== 'withdraw' ? [{ key: 'to_account_id', label: 'কোথায়', type: 'select', options }] : []),
            { key: 'amount', label: 'টাকা', type: 'money', required: true, min: 0.01 },
            { key: 'note', label: 'নোট' },
        ],
        model: { from_account_id: options[0]?.value, to_account_id: options[type === 'transfer' ? 1 : 0]?.value },
        submit: (m) => post('moves', { ...m, type, uuid: key }),
    });
    if (done) {
        load();
        moves.value.reload();
        ledger.value?.reload();
    }
}
async function cancel(row) {
    const done = await openForm({
        title: 'লেনদেন বাতিল', fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }], ok: 'বাতিল করুন', danger: true,
        submit: (m) => post(`moves/${row.id}/void`, m),
    });
    if (done) {
        load();
        moves.value.reload();
        ledger.value?.reload();
    }
}
const types = { transfer: 'স্থানান্তর', deposit: 'মালিকের জমা', withdraw: 'উত্তোলন' };
const entryTypes = { sale: 'বিক্রি', collection: 'আদায়', payment: 'সাপ্লায়ার পেমেন্ট', purchase: 'কেনা', carrying: 'পরিবহন/লেবার', expense: 'খরচ', transfer: 'স্থানান্তর', deposit: 'মালিকের জমা', withdraw: 'উত্তোলন', sale_return: 'বিক্রি ফেরত', purchase_return: 'কেনা ফেরত', opening: 'শুরুর ব্যালান্স', cash_diff: 'গণনার পার্থক্য', void: 'বাতিল' };
</script>

<template>
    <div class="tools">
        <button v-if="can('money')" type="button" class="pri" @click="move('transfer')">টাকা স্থানান্তর</button>
        <template v-if="isOwner()">
            <button type="button" @click="move('deposit')">মালিকের জমা</button>
            <button type="button" @click="move('withdraw')">মালিকের উত্তোলন</button>
            <button type="button" @click="edit()">+ নতুন অ্যাকাউন্ট</button>
        </template>
    </div>
    <div class="stats">
        <div class="card stat"><span>মোট টাকা</span><b>{{ money(total) }}</b></div>
        <div v-for="a in accounts" :key="a.id" class="card stat">
            <span>{{ a.name }} <span v-if="!a.active" class="tag">বন্ধ</span></span><b>{{ money(a.balance) }}</b>
            <div class="tools">
                <button type="button" class="sm" @click="selected = a">লেনদেন</button>
                <button v-if="isOwner()" type="button" class="sm" @click="edit(a)">সম্পাদনা</button>
            </div>
        </div>
    </div>
    <section v-if="selected" class="card">
        <h2>{{ selected.name }}-এর লেনদেন</h2>
        <Paged ref="ledger" :key="selected.id" :url="`accounts/${selected.id}/ledger`" :columns="[{ key: 'date', label: 'তারিখ', type: 'date' }, { key: 'type', label: 'ধরন' }, { key: 'note', label: 'বিবরণ' }, { key: 'in', label: 'জমা', type: 'money', class: 'green' }, { key: 'out', label: 'খরচ', type: 'money', class: 'red' }]">
            <template #type="{ row }">{{ entryTypes[row.type] || row.type }}</template>
        </Paged>
    </section>
    <section class="card">
        <h2>স্থানান্তর ও মালিকের লেনদেন</h2>
        <Paged ref="moves" url="moves" :columns="[{ key: 'date', label: 'তারিখ', type: 'date' }, { key: 'type', label: 'ধরন' }, { key: 'from', label: 'থেকে' }, { key: 'to', label: 'যেখানে' }, { key: 'amount', label: 'টাকা', type: 'money' }, { key: 'note', label: 'নোট' }]" :row-class="(r) => (r.status === 'void' ? 'off' : '')" :actions="(r) => (r.status === 'active' && can('void') ? [{ label: 'বাতিল', run: cancel, danger: true }] : [])">
            <template #type="{ row }">{{ types[row.type] }}</template>
        </Paged>
    </section>
</template>
