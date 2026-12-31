<script setup>
import { reactive, ref } from 'vue';
import { fetchBlob, get, post } from '../api';
import Paged from '../components/Paged.vue';
import { can, openForm } from '../store';
import { date, money, qty, unit, uuid } from '../util';

const filter = reactive({ q: '', from: '', to: '' });
const list = ref(null);
const view = ref(null);
const photo = ref('');
const columns = [
    { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'invoice_no', label: 'চালান' }, { key: 'supplier', label: 'সাপ্লায়ার' },
    { key: 'total', label: 'বিল', type: 'money' }, { key: 'paid', label: 'সাথে পরিশোধ', type: 'money' }, { key: 'status', label: 'অবস্থা' },
];

async function open(row) {
    photo.value = '';
    view.value = await get(`purchases/${row.id}`);
}
const showPhoto = async () => (photo.value = URL.createObjectURL(await fetchBlob('file', { path: view.value.attachment })));

async function refresh() {
    await open(view.value);
    list.value.reload();
}
async function cancel() {
    const p = view.value;
    const done = await openForm({
        title: `চালান ${p.invoice_no || p.id} বাতিল`,
        fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }],
        ok: 'বাতিল করুন', danger: true,
        submit: (m) => post(`purchases/${p.id}/void`, m),
    });
    if (done) refresh();
}
async function giveBack() {
    const p = view.value;
    const accounts = (await get('accounts')).filter((a) => a.active);
    const items = p.items.filter((i) => i.returnable > 0);
    const key = uuid();
    const done = await openForm({
        title: 'সাপ্লায়ারকে ফেরত',
        note: 'ফেরত পণ্যের দাম দেনা থেকে কমবে।',
        fields: [
            ...items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (সর্বোচ্চ ${qty(i.returnable)} ${unit(i.kind)})`, type: 'number', min: 0, max: i.returnable })),
            { key: 'refund', label: 'টাকা ফেরত পেলে (৳)', type: 'money', min: 0 },
            { key: 'refund_account_id', label: 'কোন অ্যাকাউন্টে', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
            { key: 'note', label: 'নোট', wide: true },
        ],
        model: { refund_account_id: accounts[0]?.id },
        ok: 'ফেরত দিন',
        submit: (m) => post(`purchases/${p.id}/return`, {
            uuid: key, refund: m.refund || 0, refund_account_id: m.refund_account_id, note: m.note,
            items: items.map((i) => ({ id: i.id, qty: Number(m[`q${i.id}`] || 0) })),
        }),
    });
    if (done) refresh();
}
</script>

<template>
    <section class="card">
        <div class="tools" style="margin-bottom: 12px">
            <input v-model="filter.q" class="grow" type="search" placeholder="সাপ্লায়ার বা চালান নম্বর" aria-label="খুঁজুন" />
            <input v-model="filter.from" type="date" aria-label="শুরুর তারিখ" />
            <input v-model="filter.to" type="date" aria-label="শেষ তারিখ" />
            <router-link v-if="can('purchase')" class="btn pri" to="/purchase">+ নতুন কেনা</router-link>
        </div>
        <Paged ref="list" url="purchases" :params="filter" :columns="columns" :row-class="(r) => (r.status === 'void' ? 'off' : '')" :actions="() => [{ label: 'দেখুন', run: open }]">
            <template #status="{ row }"><span class="tag" :class="row.status === 'void' ? '' : 'g'">{{ row.status === 'void' ? 'বাতিল' : 'চালু' }}</span></template>
        </Paged>
    </section>

    <Modal v-if="view" :title="`চালান ${view.invoice_no || view.id} · ${view.supplier}`" big @close="view = null">
        <p class="muted">{{ date(view.date) }} <span v-if="view.status === 'void'" class="red">· বাতিল: {{ view.void_reason }}</span> {{ view.note }}</p>
        <Grid :columns="[{ key: 'name', label: 'পণ্য' }, { key: 'qty', label: 'পরিমাণ', type: 'qty' }, { key: 'price', label: 'দর', type: 'money' }, { key: 'total', label: 'টাকা', type: 'money' }]" :rows="view.items" />
        <div>
            <div v-if="view.discount" class="line"><span>ছাড়</span><span>{{ money(view.discount) }}</span></div>
            <div class="line total"><span>বিল</span><span>{{ money(view.total) }}</span></div>
            <div class="line"><span>সাথে পরিশোধ</span><span>{{ money(view.paid) }}</span></div>
            <div v-if="view.transport || view.labour" class="line"><span>পরিবহন + লেবার</span><span>{{ money(view.transport + view.labour) }}</span></div>
        </div>
        <img v-if="photo" :src="photo" alt="চালানের ছবি" style="max-width: 100%" />
        <div class="tools end">
            <button v-if="view.attachment && !photo" type="button" @click="showPhoto">চালানের ছবি</button>
            <button v-if="view.status === 'active' && can('return')" type="button" @click="giveBack">ফেরত দিন</button>
            <button v-if="view.status === 'active' && can('void')" type="button" class="danger" @click="cancel">বাতিল করুন</button>
        </div>
    </Modal>
</template>
