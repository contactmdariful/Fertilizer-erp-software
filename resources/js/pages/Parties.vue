<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { download, get, post } from '../api';
import Paged from '../components/Paged.vue';
import { editParty, payParty } from '../party';
import { can, confirmAction, state, toast } from '../store';
import { money } from '../util';

const props = defineProps({ type: String, due: Boolean });
const router = useRouter();
const list = ref(null);
const filter = reactive({ type: props.type, q: '', due: props.due ? 1 : '' });
const customer = props.type === 'customer';
const total = ref(null);
const columns = [
    { key: 'name', label: 'নাম' }, { key: 'mobile', label: 'মোবাইল' }, { key: 'address', label: 'ঠিকানা' },
    { key: 'balance', label: customer ? 'বকেয়া' : 'দেনা', type: 'money', class: customer ? 'red' : 'amber' },
    ...(customer && props.due ? [{ key: 'promise_date', label: 'দেওয়ার কথা', type: 'date' }] : []),
];
const canPay = computed(() => (customer ? can('sell') || can('money') : can('money')));
const canEdit = computed(() => (customer ? can('sell') : can('purchase')) || can('money'));

async function loadTotal() {
    if (!props.due) return;
    const cards = (await get('dashboard')).cards;
    total.value = customer ? cards.customer_due : cards.supplier_due;
}
onMounted(loadTotal);
const reload = () => { list.value.reload(); loadTotal(); };

const actions = () => [
    canPay.value && { label: customer ? 'আদায়' : 'পেমেন্ট', primary: true, run: async (r) => (await payParty(r)) && reload() },
    { label: 'লেজার', run: (r) => router.push(`/party/${r.id}`) },
    canEdit.value && { label: 'সম্পাদনা', run: async (r) => (await editParty(props.type, r)) && reload() },
].filter(Boolean);
const add = async () => (await editParty(props.type)) && reload();

async function remindAll() {
    const all = await get('parties', { type: 'customer', due: 1, per_page: 500 });
    const ids = all.data.filter((p) => p.mobile && p.sms_enabled).map((p) => p.id);
    if (!ids.length) return toast('তাগাদা পাঠানোর মতো নম্বর নেই', true);
    if (await confirmAction('তাগাদা SMS পাঠাবেন?', `${ids.length} জন বাকিদার কাস্টমার SMS পাবেন।`, 'পাঠান', false)) {
        const res = await post('parties/remind', { ids });
        toast(`${res.queued}টি SMS পাঠানো হচ্ছে`);
    }
}
const report = computed(() => (customer ? 'due_customers' : 'payable_suppliers'));
const title = computed(() => (customer ? 'বকেয়া' : 'দেনা'));
</script>

<template>
    <div v-if="due && total !== null && total !== undefined" class="card stat"><span>{{ customer ? 'কাস্টমারের কাছে মোট পাবেন' : 'সাপ্লায়ার মোট পাবেন' }}</span><b :class="customer ? 'red' : 'amber'">{{ money(total) }}</b></div>
    <div class="tools">
        <input v-model="filter.q" class="grow" type="search" placeholder="নাম বা মোবাইল দিয়ে খুঁজুন" aria-label="খুঁজুন" />
        <button v-if="canEdit && !due" type="button" class="pri" @click="add">{{ customer ? '+ নতুন কাস্টমার' : '+ নতুন সাপ্লায়ার' }}</button>
        <button v-if="due && customer && state.app.sms_enabled && (can('money') || can('credit_sale'))" type="button" @click="remindAll">সবাইকে তাগাদা SMS</button>
        <template v-if="due && can('reports') && can('export')">
            <button type="button" @click="download(`reports/${report}/pdf`, `${title}.pdf`)">PDF</button>
            <button type="button" @click="download(`reports/${report}/xlsx`, `${title}.xlsx`)">Excel</button>
        </template>
    </div>
    <section class="card">
        <Paged ref="list" url="parties" :params="filter" :columns="columns" :actions="actions" :empty="due ? 'কোনো বাকি নেই' : 'কেউ নেই'">
            <template #mobile="{ row }"><a v-if="row.mobile" :href="`tel:${row.mobile}`">{{ row.mobile }}</a></template>
        </Paged>
    </section>
</template>
