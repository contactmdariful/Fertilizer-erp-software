<script setup>
import { ref } from 'vue';
import { get, post } from '../api';
import Paged from '../components/Paged.vue';
import { openForm } from '../store';
import { qty, round, unit, uuid } from '../util';

const props = defineProps({ kind: String });
const list = ref(null);
const columns = [{ key: 'date', label: 'তারিখ', type: 'date' }, { key: 'type', label: 'ধরন' }, { key: 'warehouse', label: 'গুদাম' }, { key: 'summary', label: 'বিবরণ' }, { key: 'note', label: 'কারণ/নোট' }, { key: 'staff', label: 'স্টাফ' }];
const types = { repack: 'ভাঙা/প্যাকিং', adjust: 'সমন্বয়', opening: 'শুরুর স্টক' };

async function create() {
    const [w, v] = await Promise.all([get('warehouses'), get('variants')]);
    const warehouses = w.filter((x) => x.active);
    const key = uuid();
    const label = (x, m) => `${x.product} · ${x.label} (আছে ${qty(x.stock[m.warehouse_id] || 0)} ${unit(x.kind)})`;
    const all = (m) => v.map((x) => ({ value: x.id, label: label(x, m) }));
    const weight = (id, n) => {
        const x = v.find((y) => y.id === id);
        return x ? round((x.kind === 'loose' ? 1 : x.weight_kg) * (Number(n) || 0), 3) : 0;
    };
    const warehouse = { key: 'warehouse_id', label: 'গুদাম', type: 'select', options: warehouses.map((x) => ({ value: x.id, label: x.name })) };
    const repack = props.kind === 'repack';
    const done = await openForm({
        title: repack ? 'বস্তা ভাঙা বা প্যাকেট করা' : 'স্টক সমন্বয়',
        note: repack ? 'যেমন: 1টি 50 কেজি বস্তা ভেঙে 50 কেজি খোলা সার, বা খোলা থেকে 5 কেজির প্যাকেট।' : 'গুনে যা কম পেলেন বিয়োগ চিহ্ন দিয়ে লিখুন (যেমন -2), বেশি পেলে ধনাত্মক।',
        fields: repack
            ? [
                  warehouse,
                  { key: 'from_variant_id', label: 'যা ভাঙবেন', type: 'select', required: true, options: all },
                  { key: 'from_qty', label: 'কতটি / কত কেজি', type: 'number', required: true, min: 0, hint: (m) => `${qty(weight(m.from_variant_id, m.from_qty))} কেজি` },
                  { key: 'to_variant_id', label: 'যা তৈরি হবে', type: 'select', required: true, options: (m) => all(m).filter((o) => v.find((x) => x.id === o.value).product_id === v.find((x) => x.id === m.from_variant_id)?.product_id && o.value !== m.from_variant_id) },
                  { key: 'to_qty', label: 'কতটি / কত কেজি', type: 'number', required: true, min: 0, hint: (m) => `${qty(weight(m.to_variant_id, m.to_qty))} কেজি` },
                  { key: 'note', label: 'নোট', wide: true },
              ]
            : [
                  warehouse,
                  { key: 'variant_id', label: 'পণ্য', type: 'select', required: true, options: all },
                  { key: 'qty', label: 'কম (−) বা বেশি (+)', type: 'number', required: true },
                  { key: 'note', label: 'কারণ', required: true, wide: true },
              ],
        model: { warehouse_id: warehouses[0]?.id, type: 'adjust' },
        submit: (m) => post(`stock-ops/${repack ? 'repack' : 'adjust'}`, { ...m, uuid: key }),
    });
    if (done) list.value.reload();
}
</script>

<template>
    <div class="tools"><button type="button" class="pri" @click="create">{{ kind === 'repack' ? '+ ভাঙুন / প্যাক করুন' : '+ নতুন সমন্বয়' }}</button></div>
    <section class="card">
        <Paged ref="list" url="stock-ops" :columns="columns" empty="এখনো কিছু নেই">
            <template #type="{ row }"><span class="tag">{{ types[row.type] }}</span></template>
        </Paged>
    </section>
</template>
