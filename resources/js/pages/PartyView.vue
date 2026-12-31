<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { download, get, post } from '../api';
import { editParty, payParty } from '../party';
import { can, state, toast } from '../store';
import { money, monthStart, today } from '../util';

const props = defineProps({ id: String });
const router = useRouter();
const data = ref(null);
const from = ref(monthStart());
const to = ref(today());
const failed = ref(false);
const load = async () => {
    try {
        data.value = await get(`parties/${props.id}`);
    } catch (e) {
        failed.value = true;
        if (!e.handled) throw e;
    }
};
onMounted(load);

const columns = (customer) => [
    { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'note', label: 'বিবরণ' },
    { key: 'plus', label: customer ? 'নিয়েছেন' : 'কেনা', type: 'money' }, { key: 'minus', label: customer ? 'দিয়েছেন' : 'পরিশোধ', type: 'money' },
    { key: 'balance', label: 'ব্যালান্স', type: 'money' },
];
const actions = (row) => (row.ref_type === 'sale' ? [{ label: 'মেমো', run: (r) => router.push(`/memo/${r.ref_id}`) }] : []);
const statement = (format) => download(`reports/statement_${data.value.party.type}/${format}`, `${data.value.party.name}.${format}`, { party_id: props.id, from: from.value, to: to.value });
async function remind() {
    const res = await post('parties/remind', { ids: [Number(props.id)] });
    toast(res.queued ? 'SMS পাঠানো হচ্ছে' : 'SMS পাঠানো যায়নি', !res.queued);
}
</script>

<template>
    <div v-if="!data" class="empty">{{ failed ? 'হিসাবটি খোলা গেল না।' : 'লোড হচ্ছে…' }}</div>
    <template v-else>
        <section class="card">
            <h2>{{ data.party.name }}</h2>
            <p class="muted">{{ data.party.address }} <a v-if="data.party.mobile" :href="`tel:${data.party.mobile}`">{{ data.party.mobile }}</a></p>
            <p class="total" :class="data.party.balance > 0 ? 'red' : 'green'">
                {{ data.party.balance >= 0 ? (data.party.type === 'customer' ? 'বকেয়া' : 'দেনা') : 'অগ্রিম' }} {{ money(Math.abs(data.party.balance)) }}
            </p>
            <div class="tools" style="margin-top: 12px">
                <button v-if="data.party.type === 'customer' ? can('sell') || can('money') : can('money')" type="button" class="pri" @click="payParty(data.party).then((r) => r && load())">
                    {{ data.party.type === 'customer' ? 'টাকা আদায়' : 'টাকা পরিশোধ' }}
                </button>
                <button type="button" @click="editParty(data.party.type, data.party).then((r) => r && load())">সম্পাদনা</button>
                <button v-if="state.app.sms_enabled && data.party.type === 'customer' && data.party.balance > 0 && data.party.mobile" type="button" @click="remind">তাগাদা SMS</button>
            </div>
        </section>
        <section class="card">
            <div class="tools" style="margin-bottom: 12px">
                <h2 class="grow">লেনদেন</h2>
                <input v-model="from" type="date" aria-label="স্টেটমেন্ট শুরু" />
                <input v-model="to" type="date" aria-label="স্টেটমেন্ট শেষ" />
                <button v-if="(data.party.type === 'customer' ? can('sell') : can('purchase')) || can('money') || can('reports')" type="button" @click="statement('pdf')">PDF</button>
                <button v-if="(data.party.type === 'customer' ? can('sell') : can('purchase')) || can('money') || can('reports')" type="button" @click="statement('xlsx')">Excel</button>
            </div>
            <Grid :columns="columns(data.party.type === 'customer')" :rows="data.entries" :actions="actions" empty="কোনো লেনদেন নেই" />
        </section>
    </template>
</template>
