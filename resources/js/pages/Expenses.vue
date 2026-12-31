<script setup>
import { ref } from 'vue';
import { fetchBlob, formData, get, post } from '../api';
import Paged from '../components/Paged.vue';
import { can, openForm } from '../store';
import { today, uuid } from '../util';

const list = ref(null);
const photo = ref('');
const columns = [
    { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'category', label: 'ধরন' }, { key: 'account', label: 'মাধ্যম' }, { key: 'staff', label: 'স্টাফ' },
    { key: 'amount', label: 'টাকা', type: 'money' }, { key: 'note', label: 'নোট' },
];

async function add() {
    const [a, w] = await Promise.all([get('accounts'), get('warehouses')]);
    const accounts = a.filter((x) => x.active);
    const key = uuid();
    const done = await openForm({
        title: 'খরচ লিখুন',
        fields: [
            { key: 'category', label: 'খরচের ধরন', required: true, suggest: ['দোকান ভাড়া', 'গুদাম ভাড়া', 'বেতন', 'বিদ্যুৎ বিল', 'পরিবহন', 'লেবার', 'আপ্যায়ন', 'মেরামত', 'অন্যান্য'] },
            { key: 'amount', label: 'টাকা', type: 'money', required: true, min: 0.01 },
            { key: 'account_id', label: 'মাধ্যম', type: 'select', options: accounts.map((x) => ({ value: x.id, label: x.name })) },
            { key: 'warehouse_id', label: 'গুদাম (ঐচ্ছিক)', type: 'select', options: [{ value: '', label: 'পুরো দোকান' }, ...w.map((x) => ({ value: x.id, label: x.name }))] },
            { key: 'date', label: 'তারিখ', type: 'date', max: today() },
            { key: 'attachment', label: 'ভাউচারের ছবি', type: 'file' },
            { key: 'note', label: 'নোট', wide: true },
        ],
        model: { account_id: accounts[0]?.id, warehouse_id: '', date: today() },
        submit: (m) => post('expenses', formData({ ...m, uuid: key })),
    });
    if (done) list.value.reload();
}
async function cancel(row) {
    const done = await openForm({
        title: 'খরচ বাতিল', fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }], ok: 'বাতিল করুন', danger: true,
        submit: (m) => post(`expenses/${row.id}/void`, m),
    });
    if (done) list.value.reload();
}
const view = async (row) => (photo.value = URL.createObjectURL(await fetchBlob('file', { path: row.attachment })));
const actions = (row) => [row.attachment && { label: 'ছবি', run: view }, row.status === 'active' && can('void') && { label: 'বাতিল', run: cancel, danger: true }].filter(Boolean);
</script>

<template>
    <div class="tools"><button v-if="can('money')" type="button" class="pri" @click="add">+ খরচ লিখুন</button></div>
    <section class="card">
        <Paged ref="list" url="expenses" :columns="columns" :actions="actions" :row-class="(r) => (r.status === 'void' ? 'off' : '')" empty="কোনো খরচ লেখা নেই" />
    </section>
    <Modal v-if="photo" title="ভাউচার" @close="photo = ''"><img :src="photo" alt="ভাউচার" style="max-width: 100%" /></Modal>
</template>
