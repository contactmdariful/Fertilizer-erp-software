<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { formData, get, post } from '../api';
import PartyPicker from '../components/PartyPicker.vue';
import { state, toast } from '../store';
import { money, round, today, unit, uuid } from '../util';

const router = useRouter();
const fresh = () => ({ uuid: uuid(), party: null, invoice_no: '', date: today(), items: [{ variant_id: '', qty: '', price: '' }], transport: '', labour: '', discount: '', paid: '', account_id: '', expense_account_id: '', note: '', attachment: null });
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
        if (v && l.price === '' && v.avg_cost) l.price = v.avg_cost;
    }
});

async function save() {
    if (!bill.party) return toast('সাপ্লায়ার বাছুন', true);
    const items = bill.items.filter((l) => l.variant_id && Number(l.qty) > 0);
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
    <form class="card" style="display: flex; flex-direction: column; gap: 16px" @submit.prevent="save">
        <div class="form">
            <div class="field">সাপ্লায়ার *<PartyPicker v-model="bill.party" type="supplier" /></div>
            <label class="field">গুদাম<select v-model.number="state.warehouse"><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option></select></label>
            <label class="field">চালান নম্বর<input v-model="bill.invoice_no" maxlength="60" /></label>
            <label class="field">তারিখ<input v-model="bill.date" type="date" :max="today()" /></label>
        </div>
        <div v-for="(l, i) in bill.items" :key="i" class="form" style="border-top: 1px solid #e3e8ef; padding-top: 12px; align-items: end">
            <label class="field">পণ্য
                <select v-model.number="l.variant_id"><option value="">বাছুন</option><option v-for="v in variants" :key="v.id" :value="v.id">{{ v.product }} · {{ v.label }}</option></select>
            </label>
            <label class="field">পরিমাণ ({{ unit(kind(l.variant_id)) }})<input v-model="l.qty" type="number" inputmode="decimal" step="any" min="0" /></label>
            <label class="field">কেনা দর (প্রতি {{ kind(l.variant_id) === 'loose' ? 'কেজি' : 'টি' }})<input v-model="l.price" type="number" inputmode="decimal" step="any" min="0" /></label>
            <div class="tools" style="justify-content: space-between; min-height: 44px">
                <b>{{ money(line(l)) }}</b>
                <button v-if="bill.items.length > 1" type="button" class="sm danger" @click="bill.items.splice(i, 1)">বাদ</button>
            </div>
        </div>
        <button type="button" style="align-self: flex-start" @click="bill.items.push({ variant_id: '', qty: '', price: '' })">+ আরেকটি পণ্য</button>

        <div class="form" style="border-top: 1px solid #e3e8ef; padding-top: 12px">
            <label class="field">সাপ্লায়ারের ছাড় (৳)<input v-model="bill.discount" type="number" step="any" min="0" /></label>
            <label class="field">পরিবহন (৳)<input v-model="bill.transport" type="number" step="any" min="0" /></label>
            <label class="field">লেবার (৳)<input v-model="bill.labour" type="number" step="any" min="0" /></label>
            <label v-if="carry" class="field">পরিবহন/লেবার কোথা থেকে দিলেন<select v-model.number="bill.expense_account_id"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
            <label class="field">সাপ্লায়ারকে এখন দিলেন (৳)<input v-model="bill.paid" type="number" step="any" min="0" /></label>
            <label v-if="Number(bill.paid)" class="field">কোন অ্যাকাউন্ট থেকে<select v-model.number="bill.account_id"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
            <label class="field">চালানের ছবি<input type="file" accept="image/*" @change="bill.attachment = $event.target.files[0]" /></label>
            <label class="field">নোট<input v-model="bill.note" maxlength="250" /></label>
        </div>
        <div>
            <div class="line total"><span>সাপ্লায়ারের বিল</span><span>{{ money(total) }}</span></div>
            <div class="line" :class="due > 0 ? 'red' : 'green'"><span>{{ due >= 0 ? 'দেনা থাকবে' : 'অগ্রিম যাবে' }}</span><b>{{ money(Math.abs(due)) }}</b></div>
            <div v-if="carry" class="line muted"><span>পরিবহন ও লেবার পণ্যের ক্রয়মূল্যে যোগ হবে</span><span>{{ money(carry) }}</span></div>
        </div>
        <button type="submit" class="pri" style="min-height: 48px" :disabled="saving">{{ saving ? 'সেভ হচ্ছে…' : 'কেনা সেভ করুন' }}</button>
    </form>
</template>
