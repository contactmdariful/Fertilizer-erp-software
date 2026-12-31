<script setup>
import { onMounted, ref } from 'vue';
import { get, post } from '../api';
import { confirmAction, openForm, state } from '../store';

const rows = ref([]);
const secret = ref(null);
const load = async () => (rows.value = await get('staff'));
onMounted(load);
const roles = { owner: 'মালিক', manager: 'ম্যানেজার', seller: 'বিক্রেতা' };
const defaults = { seller: ['sell', 'credit_sale'], manager: ['sell', 'credit_sale', 'price_change', 'return', 'purchase', 'stock', 'money', 'reports', 'export'] };

async function edit(row) {
    const warehouses = await get('warehouses');
    const done = await openForm({
        title: row ? 'স্টাফ সম্পাদনা' : 'নতুন স্টাফ',
        fields: [
            { key: 'name', label: 'নাম', required: true },
            { key: 'mobile', label: 'মোবাইল (লগইন আইডি)', type: 'tel', required: true },
            { key: 'email', label: 'ইমেইল (ঐচ্ছিক)', type: 'email' },
            { key: 'role', label: 'পদ', type: 'select', options: [{ value: 'seller', label: 'বিক্রেতা' }, { value: 'manager', label: 'ম্যানেজার' }] },
            { key: 'max_discount', label: 'প্রতি বিলে সর্বোচ্চ ছাড় (৳)', type: 'money', min: 0 },
            { key: 'warehouse_ids', label: 'কোন গুদামে কাজ করবে', type: 'checks', options: warehouses.map((w) => ({ value: w.id, label: w.name })), hint: 'ম্যানেজারের কিছু না বাছলে সব গুদাম' },
            { key: 'custom', label: 'অনুমতি নিজে ঠিক করব', type: 'checkbox', wide: true },
            { key: 'permissions', label: 'অনুমতি', type: 'checks', show: (m) => m.custom, options: Object.entries(state.app.permissions).map(([value, label]) => ({ value, label })) },
        ],
        model: row
            ? { name: row.name, mobile: row.mobile, email: row.email, role: row.role, max_discount: row.max_discount, warehouse_ids: row.assigned, custom: JSON.stringify([...row.permissions].sort()) !== JSON.stringify([...defaults[row.role]].sort()), permissions: row.permissions }
            : { role: 'seller', max_discount: 0, warehouse_ids: warehouses.slice(0, 1).map((w) => w.id), custom: false, permissions: [...defaults.seller] },
        submit: async (m) => {
            const body = { ...m, permissions: m.custom ? m.permissions : null };
            delete body.custom;
            if (!m.custom) delete body.permissions;
            const res = await post(row ? `staff/${row.id}` : 'staff', body);
            if (res.password) secret.value = { name: m.name, mobile: m.mobile, password: res.password };
        },
    });
    if (done) load();
}

async function act(row, action, title, note) {
    if (!(await confirmAction(title, note))) return;
    const res = await post(`staff/${row.id}/${action}`);
    if (res.password) secret.value = { name: row.name, mobile: row.mobile, password: res.password };
    load();
}
const actions = (row) =>
    row.role === 'owner'
        ? []
        : [
              { label: 'সম্পাদনা', run: edit },
              { label: 'পাসওয়ার্ড রিসেট', run: (r) => act(r, 'reset', 'পাসওয়ার্ড রিসেট করবেন?', `${r.name}-এর সব ডিভাইস থেকে লগআউট হবে।`) },
              { label: 'লগআউট', run: (r) => act(r, 'logout', 'সব ডিভাইস থেকে লগআউট করবেন?', r.name) },
              row.active
                  ? { label: 'বন্ধ', danger: true, run: (r) => act(r, 'disable', 'অ্যাকাউন্ট বন্ধ করবেন?', `${r.name} আর লগইন করতে পারবে না। তার আগের হিসাব থাকবে।`) }
                  : { label: 'চালু', run: (r) => act(r, 'enable', 'আবার চালু করবেন?', r.name) },
          ];
</script>

<template>
    <div class="tools"><button type="button" class="pri" @click="edit()">+ নতুন স্টাফ</button></div>
    <section class="card">
        <Grid :columns="[{ key: 'name', label: 'নাম' }, { key: 'mobile', label: 'মোবাইল' }, { key: 'role', label: 'পদ' }, { key: 'active', label: 'অবস্থা' }, { key: 'last_seen', label: 'শেষ ব্যবহার' }]" :rows="rows" :actions="actions">
            <template #role="{ row }">{{ roles[row.role] }}</template>
            <template #active="{ row }"><span class="tag" :class="row.active ? 'g' : 'r'">{{ row.active ? 'চালু' : 'বন্ধ' }}</span></template>
            <template #last_seen="{ row }">{{ row.last_seen ? new Date(row.last_seen.replace(' ', 'T') + '+06:00').toLocaleString('en-GB') : '—' }}</template>
        </Grid>
    </section>
    <Modal v-if="secret" title="অস্থায়ী পাসওয়ার্ড" @close="secret = null">
        <p>{{ secret.name }} ({{ secret.mobile }})-কে এটি দিন। এই পাসওয়ার্ড একবারই দেখানো হবে, প্রথম লগইনে বদলাতে হবে।</p>
        <p class="total" style="font-family: monospace; letter-spacing: 2px">{{ secret.password }}</p>
        <div class="tools end"><button type="button" class="pri" @click="secret = null">ঠিক আছে</button></div>
    </Modal>
</template>
