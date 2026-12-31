<script setup>
import { ref } from 'vue';
import { get, post } from '../api';
import Paged from '../components/Paged.vue';
import { can, confirmAction, openForm } from '../store';
import { qty, unit, uuid } from '../util';

const list = ref(null);
const columns = [{ key: 'date', label: 'তারিখ', type: 'date' }, { key: 'from', label: 'থেকে' }, { key: 'to', label: 'যেখানে' }, { key: 'items', label: 'পণ্য' }, { key: 'status', label: 'অবস্থা' }];
const statuses = { sent: ['পথে', 'a'], received: ['গৃহীত', 'g'], cancelled: ['বাতিল', ''] };

async function send() {
    const [w, v] = await Promise.all([get('warehouses', { all: 1 }), get('variants')]);
    const from = w.filter((x) => x.mine && x.active);
    const to = w.filter((x) => x.active);
    const key = uuid();
    const lines = [1, 2, 3, 4];
    const options = (m) => [{ value: '', label: '—' }, ...v.filter((x) => (x.stock[m.from_warehouse_id] || 0) > 0).map((x) => ({ value: x.id, label: `${x.product} · ${x.label} (আছে ${qty(x.stock[m.from_warehouse_id])} ${unit(x.kind)})` }))];
    const done = await openForm({
        title: 'গুদাম থেকে গুদামে পাঠান',
        fields: [
            { key: 'from_warehouse_id', label: 'কোথা থেকে', type: 'select', options: from.map((x) => ({ value: x.id, label: x.name })) },
            { key: 'to_warehouse_id', label: 'কোথায়', type: 'select', required: true, options: to.map((x) => ({ value: x.id, label: x.name })) },
            ...lines.flatMap((n) => [
                { key: `v${n}`, label: `পণ্য ${n}`, type: 'select', options },
                { key: `q${n}`, label: 'পরিমাণ', type: 'number', min: 0 },
            ]),
            { key: 'note', label: 'নোট (গাড়ি, চালক)', wide: true },
        ],
        model: { from_warehouse_id: from[0]?.id, to_warehouse_id: to.find((x) => x.id !== from[0]?.id)?.id },
        ok: 'পাঠান',
        submit: (m) => post('transfers', {
            uuid: key, from_warehouse_id: m.from_warehouse_id, to_warehouse_id: m.to_warehouse_id, note: m.note,
            items: lines.filter((n) => m[`v${n}`] && m[`q${n}`]).map((n) => ({ variant_id: m[`v${n}`], qty: m[`q${n}`] })),
        }),
    });
    if (done) list.value.reload();
}

async function receive(row) {
    const done = await openForm({
        title: `${row.from} থেকে গ্রহণ`,
        note: 'যা হাতে পেলেন সেই পরিমাণ লিখুন। কম হলে কারণ দিন।',
        fields: [...row.items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (পাঠানো ${qty(i.qty)})`, type: 'number', min: 0, max: i.qty, required: true })), { key: 'note', label: 'কম পেলে কারণ', wide: true }],
        model: Object.fromEntries(row.items.map((i) => [`q${i.id}`, i.qty])),
        ok: 'গ্রহণ করুন',
        submit: (m) => post(`transfers/${row.id}/receive`, { note: m.note, items: row.items.map((i) => ({ id: i.id, qty: m[`q${i.id}`] })) }),
    });
    if (done) list.value.reload();
}
async function cancel(row) {
    if (await confirmAction('স্থানান্তর বাতিল করবেন?', 'মাল আগের গুদামের স্টকে ফিরে যাবে।')) {
        await post(`transfers/${row.id}/cancel`);
        list.value.reload();
    }
}
const actions = (row) => [row.can_receive && { label: 'গ্রহণ', run: receive, primary: true }, row.can_cancel && can('stock') && { label: 'বাতিল', run: cancel, danger: true }].filter(Boolean);
</script>

<template>
    <div class="tools"><button v-if="can('stock')" type="button" class="pri" @click="send">+ নতুন স্থানান্তর</button></div>
    <section class="card">
        <Paged ref="list" url="transfers" :columns="columns" :actions="actions" empty="কোনো স্থানান্তর নেই">
            <template #items="{ row }"><span><span v-for="i in row.items" :key="i.id" style="display: block">{{ i.name }} × {{ qty(i.qty) }}<span v-if="i.received_qty !== null && i.received_qty < i.qty" class="red"> (পেয়েছে {{ qty(i.received_qty) }})</span></span></span></template>
            <template #status="{ row }"><span class="tag" :class="statuses[row.status][1]">{{ statuses[row.status][0] }}</span></template>
        </Paged>
    </section>
</template>
