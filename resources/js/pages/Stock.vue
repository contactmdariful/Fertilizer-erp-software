<script setup>
import { computed, onMounted, ref } from 'vue';
import { get, post } from '../api';
import { isOwner, openForm } from '../store';
import { money, qty, round, unit, uuid } from '../util';

const variants = ref([]);
const warehouses = ref([]);
const q = ref('');

async function load() {
    const [v, w] = await Promise.all([get('variants'), get('warehouses')]);
    variants.value = v;
    warehouses.value = w;
}
onMounted(load);

const rows = computed(() =>
    variants.value
        .filter((v) => `${v.product} ${v.label}`.toLowerCase().includes(q.value.trim().toLowerCase()))
        .map((v) => ({
            id: v.id, name: `${v.product} · ${v.label}`, unit: unit(v.kind), total: v.total_stock, low: v.low_stock > 0 && v.total_stock <= v.low_stock,
            tons: round((v.total_stock * (v.kind === 'loose' ? 1 : v.weight_kg)) / 1000, 3),
            value: v.avg_cost === null ? null : round(v.avg_cost * v.total_stock),
            ...Object.fromEntries(warehouses.value.map((w) => [`w${w.id}`, v.stock[w.id] || 0])),
        })),
);
const columns = computed(() => [
    { key: 'name', label: 'পণ্য' },
    ...(warehouses.value.length > 1 ? warehouses.value.map((w) => ({ key: `w${w.id}`, label: w.name, type: 'qty' })) : []),
    { key: 'total', label: 'মোট', type: 'qty' },
    { key: 'unit', label: 'একক' },
    { key: 'tons', label: 'টন', type: 'qty' },
    ...(variants.value.some((v) => v.avg_cost !== null) ? [{ key: 'value', label: 'ক্রয়মূল্য', type: 'money' }] : []),
]);
const tons = computed(() => round(rows.value.reduce((s, r) => s + r.tons, 0), 3));
const value = computed(() => rows.value.reduce((s, r) => s + (r.value || 0), 0));

async function opening() {
    const key = uuid();
    const done = await openForm({
        title: 'শুরুর স্টক যোগ করুন',
        note: 'খাতা থেকে বর্তমান মজুত তোলার জন্য। এটি লাভ-ক্ষতিতে ধরা হয় না।',
        fields: [
            { key: 'warehouse_id', label: 'গুদাম', type: 'select', options: warehouses.value.map((w) => ({ value: w.id, label: w.name })) },
            { key: 'variant_id', label: 'পণ্য', type: 'select', required: true, options: variants.value.map((v) => ({ value: v.id, label: `${v.product} · ${v.label}` })) },
            { key: 'qty', label: 'পরিমাণ (টি বা কেজি)', type: 'number', required: true, min: 0 },
            { key: 'cost_price', label: 'ক্রয় দর (প্রতি টি/কেজি, ৳)', type: 'money', required: true, min: 0 },
        ],
        model: { warehouse_id: warehouses.value[0]?.id, type: 'opening' },
        submit: (m) => post('stock-ops/adjust', { ...m, uuid: key }),
    });
    if (done) load();
}
</script>

<template>
    <div class="tools">
        <input v-model="q" class="grow" type="search" placeholder="পণ্য খুঁজুন" aria-label="পণ্য খুঁজুন" />
        <button v-if="isOwner()" type="button" @click="opening">+ শুরুর স্টক</button>
        <router-link v-if="isOwner()" class="btn" to="/products">পণ্য ও দাম</router-link>
    </div>
    <section class="card">
        <p class="muted" style="margin-bottom: 8px">মোট {{ qty(tons) }} টন<template v-if="value"> · ক্রয়মূল্য {{ money(value) }}</template></p>
        <Grid :columns="columns" :rows="rows" empty="কোনো পণ্য নেই">
            <template #total="{ row }"><span :class="{ 'tag r': row.low }">{{ qty(row.total) }}</span></template>
        </Grid>
    </section>
</template>
