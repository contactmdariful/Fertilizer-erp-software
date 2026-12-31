<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { formData, get, post } from '../api';
import PartyPicker from '../components/PartyPicker.vue';
import { isOwner, state, toast } from '../store';
import { money, round, today, unit, uuid } from '../util';

const router = useRouter();
const blank = () => ({ variant_id: '', qty: '', price: '', sale_price: '' });
const fresh = () => ({ uuid: uuid(), party: null, invoice_no: '', date: today(), items: [blank()], transport: '', labour: '', discount: '', paid: '', account_id: '', expense_account_id: '', note: '', attachment: null });
const bill = reactive(fresh());
const variants = ref([]);
const accounts = ref([]);
const warehouses = ref([]);
const saving = ref(false);

const kind = (id) => variants.value.find((v) => v.id === id)?.kind;
const line = (l) => round((Number(l.qty) || 0) * (Number(l.price) || 0));
const subtotal = computed(() => round(bill.items.reduce((s, l) => s + line(l), 0)));
const total = computed(() => round(subtotal.value - (Number(bill.discount) || 0)));
const carry = computed(() => round((Number(bill.transport) || 0) + (Number(bill.labour) || 0)));
const due = computed(() => round(total.value - (Number(bill.paid) || 0)));

onMounted(async () => {
    const [v, a, w] = await Promise.all([get('variants'), get('accounts'), get('warehouses')]);
    variants.value = v;
    accounts.value = a.filter((x) => x.active);
    warehouses.value = w.filter((x) => x.active && x.mine);
    bill.account_id = bill.expense_account_id = accounts.value[0]?.id;
});
watch(() => bill.items.map((l) => l.variant_id).join(), () => {
    for (const l of bill.items) {
        const v = variants.value.find((x) => x.id === l.variant_id);
        if (v && l.picked !== v.id) {
            l.picked = v.id;
            l.price = v.avg_cost || '';
            l.sale_price = v.sale_price || '';
        }
    }
});

async function save() {
    if (!bill.party) return toast('সাপ্লায়ার বাছুন', true);
    const items = bill.items.filter((l) => l.variant_id && Number(l.qty) > 0).map(({ picked, ...l }) => l);
    if (!items.length) return toast('অন্তত একটি পণ্য ও পরিমাণ দিন', true);
    saving.value = true;
    try {
        const { party, ...rest } = bill;
        const res = await post('purchases', formData({ ...rest, party_id: party.id, warehouse_id: state.warehouse, items }));
        toast(`কেনা সেভ হয়েছে (চালান ${bill.invoice_no || res.id})`);
        router.push('/purchases');
    } catch (e) {
        if (e.status && e.status < 500) bill.uuid = uuid();
        if (!e.handled) throw e;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <form class="buy" @submit.prevent="save">
        <div class="col">
            <section class="card step">
                <header><b>1</b><div><h2>কার কাছ থেকে, কোন গুদামে</h2><small>সাপ্লায়ার, গুদাম, তারিখ ও চালান নম্বর</small></div><Icon name="truck" :size="22" /></header>
                <div class="form">
                    <div class="field">সাপ্লায়ার *<PartyPicker v-model="bill.party" type="supplier" /></div>
                    <label class="field">গুদাম<select v-model.number="state.warehouse"><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option></select></label>
                    <label class="field">তারিখ<input v-model="bill.date" type="date" :max="today()" /></label>
                    <label class="field">চালান নম্বর<input v-model="bill.invoice_no" maxlength="60" /></label>
                </div>
            </section>

            <section class="card step">
                <header><b>2</b><div><h2>কী কিনলেন</h2><small>পণ্য বাছুন, পরিমাণ ও ক্রয়দর লিখুন</small></div><Icon name="box" :size="22" /></header>
                <div class="sheet goods" :class="{ nosale: !isOwner() }">
                    <div class="hd"><span>পণ্য</span><span>পরিমাণ</span><span>ক্রয়দর (৳)</span><span v-if="isOwner()">বিক্রির দর (৳)</span><span class="right">মোট</span><span></span></div>
                    <div v-for="(l, i) in bill.items" :key="i" class="ln">
                        <label class="name"><small>পণ্য</small>
                            <select v-model.number="l.variant_id" aria-label="পণ্য"><option value="">পণ্য বাছুন</option><option v-for="v in variants" :key="v.id" :value="v.id">{{ v.product }} · {{ v.label }}</option></select>
                        </label>
                        <label><small>পরিমাণ ({{ unit(kind(l.variant_id)) }})</small><input v-model="l.qty" type="number" inputmode="decimal" step="any" min="0" aria-label="পরিমাণ" :placeholder="kind(l.variant_id) === 'loose' ? 'কেজি' : 'কয় বস্তা/টি'" /></label>
                        <label><small>ক্রয়দর (৳)</small><input v-model="l.price" type="number" inputmode="decimal" step="any" min="0" aria-label="ক্রয়দর" /></label>
                        <label v-if="isOwner()"><small>বিক্রির দর (৳)</small><input v-model="l.sale_price" type="number" inputmode="decimal" step="any" min="0" aria-label="বিক্রির দর" /></label>
                        <b class="amt">{{ money(line(l)) }}</b>
                        <button type="button" class="x" aria-label="বাদ দিন" :disabled="bill.items.length === 1" @click="bill.items.splice(i, 1)">×</button>
                    </div>
                </div>
                <button type="button" style="align-self: flex-start" @click="bill.items.push(blank())"><Icon name="plus" />আরেকটি পণ্য</button>
            </section>

            <section class="card step">
                <header><b>3</b><div><h2>বাড়তি খরচ ও ছাড়</h2><small>না থাকলে খালি রাখুন। গাড়ি ভাড়া ও লেবার ক্রয়মূল্যে যোগ হবে</small></div><Icon name="coin" :size="22" /></header>
                <div class="form">
                    <label class="field">গাড়ি ভাড়া (৳)<input v-model="bill.transport" type="number" inputmode="decimal" step="any" min="0" /></label>
                    <label class="field">লেবার (৳)<input v-model="bill.labour" type="number" inputmode="decimal" step="any" min="0" /></label>
                    <label class="field">সাপ্লায়ারের ছাড় (৳)<input v-model="bill.discount" type="number" inputmode="decimal" step="any" min="0" /></label>
                    <label v-if="carry" class="field">ভাড়া/লেবার কোথা থেকে দিলেন<select v-model.number="bill.expense_account_id"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                    <label class="field">চালানের ছবি<input type="file" accept="image/*" @change="bill.attachment = $event.target.files[0]" /></label>
                    <label class="field">নোট<input v-model="bill.note" maxlength="250" /></label>
                </div>
            </section>
        </div>

        <section class="card step panel">
            <header><b>4</b><div><h2>টাকা দিন ও সেভ করুন</h2><small>এখন কত দিলেন</small></div><Icon name="wallet" :size="22" /></header>
            <div>
                <div class="line"><span>পণ্যের দাম</span><b>{{ money(subtotal) }}</b></div>
                <div v-if="Number(bill.discount)" class="line"><span>ছাড়</span><b>− {{ money(Number(bill.discount)) }}</b></div>
                <div v-if="carry" class="line"><span>ভাড়া ও লেবার</span><b>{{ money(carry) }}</b></div>
                <div v-if="carry" class="line"><span>মালের মোট খরচ</span><b>{{ money(round(total + carry)) }}</b></div>
            </div>
            <div class="total-box"><span>সাপ্লায়ারের বিল</span><b>{{ money(total) }}</b></div>
            <label class="field">সাপ্লায়ারকে এখন দিলেন (৳)<input v-model="bill.paid" type="number" inputmode="decimal" step="any" min="0" /></label>
            <label v-if="Number(bill.paid)" class="field">কোন অ্যাকাউন্ট থেকে<select v-model.number="bill.account_id"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
            <div class="line total" :class="due > 0 ? 'red' : 'green'"><span>{{ due >= 0 ? 'সাপ্লায়ার পাবেন' : 'অগ্রিম যাবে' }}</span><span>{{ money(Math.abs(due)) }}</span></div>
            <button type="submit" class="pri big-btn" :disabled="saving"><Icon name="check" />{{ saving ? 'সেভ হচ্ছে…' : 'কেনা সেভ করুন' }}</button>
        </section>
    </form>
</template>
