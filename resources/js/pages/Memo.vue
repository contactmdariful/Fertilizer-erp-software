<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { download, fetchBlob, get, post } from '../api';
import { can, openForm, state } from '../store';
import { date, money, qty, today, unit, uuid } from '../util';

const props = defineProps({ id: String });
const route = useRoute();
const router = useRouter();
const sale = ref(null);
const size = ref(state.app.memo_size || '80');
const style = document.createElement('style');
document.head.appendChild(style);
watch(size, (s) => (style.textContent = `@page{size:${s === 'A4' ? 'A4' : `${s}mm auto`};margin:${s === 'A4' ? '12mm' : '2mm'}}`), { immediate: true });
onBeforeUnmount(() => style.remove());

const failed = ref(false);
const load = async () => {
    try {
        sale.value = await get(`sales/${props.id}`);
    } catch (e) {
        failed.value = true;
        if (!e.handled) throw e;
    }
};
onMounted(async () => {
    await load();
    if (sale.value && route.query.print) {
        await nextTick();
        await document.fonts.ready;
        window.print();
    }
});
const print = () => window.print();

async function share() {
    const blob = await fetchBlob(`sales/${props.id}/pdf`);
    const file = new File([blob], `memo-${props.id}.pdf`, { type: 'application/pdf' });
    if (navigator.canShare?.({ files: [file] })) await navigator.share({ files: [file], title: `মেমো ${props.id}` }).catch(() => {});
    else download(`sales/${props.id}/pdf`, `memo-${props.id}.pdf`);
}

async function voidBill() {
    const done = await openForm({
        title: `মেমো ${props.id} বাতিল`,
        note: 'বাতিল করলে স্টক, বাকি ও টাকা আগের অবস্থায় ফিরবে।',
        fields: [{ key: 'reason', label: 'বাতিলের কারণ', type: 'textarea', required: true }],
        ok: 'বিল বাতিল করুন',
        danger: true,
        submit: (m) => post(`sales/${props.id}/void`, m),
    });
    if (done) load();
}

/** Put the same goods back into the POS as a new bill. */
function copy() {
    const s = sale.value;
    state.warehouse = s.warehouse_id;
    localStorage.setItem(`cart-${state.user.id}`, JSON.stringify({
        uuid: uuid(), date: today(), payments: [], items: s.items.map((i) => ({ variant_id: i.variant_id, name: i.name, kind: i.kind, qty: i.qty, amount: i.total, price: i.price, list: i.price, stock: 0 })),
    }));
    router.push('/pos');
}

async function giveBack() {
    const accounts = (await get('accounts')).filter((a) => a.active);
    const items = sale.value.items.filter((i) => i.returnable > 0);
    const key = uuid();
    const done = await openForm({
        title: `মেমো ${props.id} থেকে ফেরত`,
        note: sale.value.party_id ? 'ফেরত পণ্যের দাম বকেয়া থেকে কমবে। নগদ ফেরত দিলে টাকার ঘরে লিখুন।' : 'নগদ ক্রেতা: পুরো দাম টাকা ফেরত যাবে।',
        fields: [
            ...items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (সর্বোচ্চ ${qty(i.returnable)} ${unit(i.kind)})`, type: 'number', min: 0, max: i.returnable })),
            { key: 'refund', label: 'নগদ ফেরত (৳)', type: 'money', min: 0, show: () => !!sale.value.party_id },
            { key: 'refund_account_id', label: 'কোন অ্যাকাউন্ট থেকে', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
            { key: 'damaged', label: 'মাল নষ্ট (স্টকে ফিরবে না)', type: 'checkbox', wide: true },
            { key: 'note', label: 'নোট', wide: true },
        ],
        model: { refund_account_id: accounts[0]?.id, damaged: false },
        ok: 'ফেরত নিন',
        submit: (m) => post(`sales/${props.id}/return`, {
            uuid: key, refund: m.refund || 0, refund_account_id: m.refund_account_id, damaged: m.damaged, note: m.note,
            items: items.map((i) => ({ id: i.id, qty: Number(m[`q${i.id}`] || 0) })),
        }),
    });
    if (done) load();
}

const active = computed(() => sale.value?.status === 'active');
</script>

<template>
    <div v-if="!sale" class="empty">{{ failed ? 'এই মেমো খোলা গেল না।' : 'লোড হচ্ছে…' }}</div>
    <template v-else>
        <div class="tools noprint">
            <button type="button" class="pri" @click="print">প্রিন্ট</button>
            <button type="button" @click="share">PDF পাঠান</button>
            <select v-model="size" aria-label="কাগজের মাপ"><option value="58">58mm</option><option value="80">80mm</option><option value="A4">A4</option></select>
            <router-link v-if="can('sell')" class="btn" to="/pos">নতুন বিক্রি</router-link>
            <button v-if="can('sell')" type="button" @click="copy">কপি করে নতুন বিল</button>
            <button v-if="active && can('return') && sale.items.some((i) => i.returnable > 0)" type="button" @click="giveBack">ফেরত নিন</button>
            <button v-if="active && can('void') && sale.items.every((i) => i.returnable >= i.qty)" type="button" class="danger" @click="voidBill">বিল বাতিল</button>
        </div>
        <div v-if="!active" class="card red">বাতিল বিল। কারণ: {{ sale.void_reason }}</div>
        <div class="memo" :class="`s${size}`">
            <h2>{{ state.app.shop_name }}</h2>
            <div class="c">{{ state.app.shop_address }}</div>
            <div class="c">{{ state.app.shop_mobile }}</div>
            <div class="c">মেমো {{ sale.id }} · {{ date(sale.date) }} · {{ sale.time }}</div>
            <div class="c">{{ sale.customer }} {{ sale.mobile }}</div>
            <div v-if="!active" class="c"><b>বাতিল</b></div>
            <table>
                <thead><tr><th>পণ্য</th><th class="n">পরিমাণ</th><th class="n">টাকা</th></tr></thead>
                <tbody>
                    <tr v-for="i in sale.items" :key="i.id">
                        <td>{{ i.name }}<br />{{ money(i.price) }}</td>
                        <td class="n">{{ qty(i.qty) }} {{ i.kind === 'loose' ? 'কেজি' : '' }}</td>
                        <td class="n">{{ money(i.total) }}</td>
                    </tr>
                    <tr v-if="sale.discount"><td colspan="2">ছাড়</td><td class="n">−{{ money(sale.discount) }}</td></tr>
                    <tr v-if="sale.extra"><td colspan="2">ভাড়া/অন্যান্য</td><td class="n">{{ money(sale.extra) }}</td></tr>
                    <tr><td colspan="2"><b>মোট</b></td><td class="n"><b>{{ money(sale.total) }}</b></td></tr>
                    <tr><td colspan="2">জমা</td><td class="n">{{ money(sale.paid) }}</td></tr>
                    <tr v-if="sale.due"><td colspan="2">এই বিলে বাকি</td><td class="n">{{ money(sale.due) }}</td></tr>
                    <tr v-if="sale.balance !== null"><td colspan="2"><b>বর্তমান মোট বকেয়া</b></td><td class="n"><b>{{ money(sale.balance) }}</b></td></tr>
                </tbody>
            </table>
            <div class="c">বিক্রেতা: {{ sale.staff }}</div>
            <div class="c">{{ state.app.memo_footer }}</div>
        </div>
    </template>
</template>
