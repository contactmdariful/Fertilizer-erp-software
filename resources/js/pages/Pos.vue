<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { del, get, post } from '../api';
import PartyPicker from '../components/PartyPicker.vue';
import { can, confirmAction, isOwner, openForm, state, toast } from '../store';
import { money, qty, round, today, unit, uuid } from '../util';

const router = useRouter();
const STORE = `cart-${state.user.id}`;
const fresh = () => ({ uuid: uuid(), party: null, items: [], discount: '', extra: '', payments: [], note: '', sms: true, held_id: null, wholesale: false, date: today(), toDue: true });

const saved = JSON.parse(localStorage.getItem(STORE) || 'null');
const bill = reactive(saved ? { ...fresh(), ...saved, date: today() } : fresh());
const variants = ref([]);
const accounts = ref([]);
const warehouses = ref([]);
const q = ref('');
const saving = ref(false);
const search = ref(null);
const picker = ref(null);
const cartBox = ref(null);
const last = ref(null);

watch(bill, () => localStorage.setItem(STORE, JSON.stringify(bill)), { deep: true });

const stockOf = (v) => v.stock[state.warehouse] || 0;
const shown = computed(() => {
    const words = q.value.trim().toLowerCase().split(/\s+/);
    return variants.value.filter((v) => words.every((w) => `${v.product} ${v.brand || ''} ${v.label}`.toLowerCase().includes(w)));
});
const lineTotal = (l) => round((Number(l.qty) || 0) * (Number(l.price) || 0));
const subtotal = computed(() => round(bill.items.reduce((s, l) => s + lineTotal(l), 0)));
const total = computed(() => round(subtotal.value - (Number(bill.discount) || 0) + (Number(bill.extra) || 0)));
// a walk-in buyer cannot owe, so with nothing typed the whole bill is taken as cash
const cash = computed(() => accounts.value[0]?.id);
const tendered = computed(() => (bill.party || bill.payments.length || !cash.value ? bill.payments : [{ account_id: cash.value, amount: total.value }]));
const given = computed(() => round(tendered.value.reduce((s, p) => s + (Number(p.amount) || 0), 0)));
const due = computed(() => round(Math.max(0, total.value - given.value)));
const over = computed(() => round(Math.max(0, given.value - total.value)));
// money beyond this bill can settle the customer's earlier due; anything else is change
const toOldDue = computed(() => (bill.party && bill.toDue ? Math.min(over.value, Math.max(0, bill.party.balance)) : 0));
const change = computed(() => round(over.value - toOldDue.value));
const count = (id) => bill.items.find((l) => l.variant_id === id)?.qty;

const problem = computed(() => {
    if (!bill.items.length) return 'পণ্য যোগ করুন';
    if (bill.items.some((l) => !(Number(l.qty) > 0))) return 'পরিমাণ দিন';
    const short = bill.items.find((l) => Number(l.qty) > l.stock);
    if (short) return `${short.name}: গুদামে আছে ${qty(short.stock)} ${unit(short.kind)}`;
    if (total.value < 0) return 'ছাড় বেশি হয়ে গেছে';
    if (due.value > 0 && !bill.party) return 'বাকি রাখতে কাস্টমার বাছুন';
    if (due.value > 0 && !can('credit_sale')) return 'বাকিতে বিক্রির অনুমতি নেই';
    if (due.value > 0 && bill.party?.credit_limit && !isOwner() && bill.party.balance + due.value > bill.party.credit_limit) return 'কাস্টমারের বাকির সীমা পেরিয়ে যাচ্ছে';
    return '';
});

async function load() {
    const [v, a, w] = await Promise.all([get('variants'), get('accounts'), get('warehouses')]);
    variants.value = v;
    accounts.value = a.filter((x) => x.active);
    warehouses.value = w.filter((x) => x.active);
    if (!warehouses.value.some((x) => x.id === state.warehouse)) state.warehouse = warehouses.value[0]?.id;
    refreshLines();
    if (bill.party) {
        const res = await get(`parties/${bill.party.id}`, {}, { quiet: true }).catch(() => null);
        if (res) bill.party = res.party;
    }
}

function refreshLines() {
    bill.items = bill.items.filter((l) => variants.value.some((v) => v.id === l.variant_id));
    for (const l of bill.items) {
        const v = variants.value.find((x) => x.id === l.variant_id);
        l.stock = stockOf(v);
        l.list = listPrice(v);
        if (!can('price_change')) l.price = l.list;
    }
}
const listPrice = (v) => (bill.wholesale && v.wholesale_price > 0 ? v.wholesale_price : v.sale_price);
watch(() => state.warehouse, refreshLines);
watch(() => bill.wholesale, () => {
    for (const l of bill.items) {
        const v = variants.value.find((x) => x.id === l.variant_id);
        l.price = l.list = listPrice(v);
        if (l.kind === 'loose') l.amount = lineTotal(l);
    }
});

function add(v) {
    if (stockOf(v) <= 0) {
        const other = warehouses.value.filter((w) => v.stock[w.id] > 0).map((w) => `${w.name}: ${qty(v.stock[w.id])}`);
        return toast(other.length ? `এই গুদামে নেই। আছে — ${other.join(', ')}` : 'স্টকে নেই', true);
    }
    const line = bill.items.find((l) => l.variant_id === v.id);
    if (line) {
        if (line.kind === 'pack') line.qty = Math.min(Number(line.qty) + 1, line.stock);
    } else {
        const price = listPrice(v);
        bill.items.push({ variant_id: v.id, name: `${v.product} · ${v.label}`, kind: v.kind, qty: v.kind === 'pack' ? 1 : '', amount: '', price, list: price, stock: stockOf(v) });
    }
}
const step = (l, by) => {
    const next = Number(l.qty) + by;
    if (next <= 0) bill.items.splice(bill.items.indexOf(l), 1);
    else l.qty = Math.min(next, l.stock);
};
const byQty = (l) => (l.amount = l.qty ? lineTotal(l) : '');
const byAmount = (l) => (l.qty = l.price > 0 && l.amount ? round(l.amount / l.price, 3) : '');

function enter() {
    if (shown.value.length) {
        add(shown.value[0]);
        q.value = '';
    }
}

function pay(account, amount) {
    if (!account) return; // accounts are still loading
    bill.payments = [{ account_id: account, amount: round(amount) }];
}
const addPayment = () => bill.payments.push({ account_id: accounts.value.find((a) => !bill.payments.some((p) => p.account_id === a.id))?.id || accounts.value[0]?.id, amount: due.value || '' });

/** Split what was handed over into "for this bill", "for old due" and change. */
function payload() {
    let left = total.value;
    let extra = toOldDue.value;
    let extraAccount = null;
    const payments = [];
    for (const p of tendered.value) {
        const amount = Number(p.amount) || 0;
        const use = round(Math.min(amount, Math.max(0, left)));
        left = round(left - use);
        if (use > 0) payments.push({ account_id: p.account_id, amount: use });
        if (amount > use && extra > 0) extraAccount = p.account_id;
    }
    return {
        uuid: bill.uuid, warehouse_id: state.warehouse, party_id: bill.party?.id, date: bill.date,
        items: bill.items.map((l) => ({ variant_id: l.variant_id, qty: Number(l.qty), price: Number(l.price) })),
        discount: Number(bill.discount) || 0, extra: Number(bill.extra) || 0, payments, note: bill.note, sms: bill.sms, held_id: bill.held_id,
        ...(extra > 0 && extraAccount ? { extra_collection: extra, extra_account_id: extraAccount } : {}),
    };
}

async function save(print = false) {
    if (saving.value) return;
    if (problem.value) return toast(problem.value, true);
    saving.value = true;
    try {
        const res = await post('sales', payload());
        const summary = { id: res.id, total: total.value, due: due.value, change: change.value };
        Object.assign(bill, fresh());
        if (print) return router.push(`/memo/${res.id}?print=1`);
        last.value = summary;
        load();
    } catch (e) {
        if (e.status && e.status < 500) bill.uuid = uuid(); // rejected, nothing was written
        if (!e.handled) throw e;
        load();
    } finally {
        saving.value = false;
    }
}

async function hold() {
    if (!bill.items.length) return;
    await openForm({
        title: 'বিল হোল্ড করুন',
        fields: [{ key: 'label', label: 'চেনার জন্য নাম', required: true, wide: true }],
        model: { label: bill.party?.name || `বিল ${new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}` },
        ok: 'হোল্ড করুন',
        submit: async (m) => {
            await post('held', { warehouse_id: state.warehouse, label: m.label, data: { ...bill, held_id: null } });
            // a resumed bill that is held again replaces its old entry
            if (bill.held_id) await del(`held/${bill.held_id}`).catch(() => {});
            Object.assign(bill, fresh());
        },
    });
}

async function clear() {
    if (await confirmAction('বিল খালি করবেন?', 'এই বিলের সব পণ্য মুছে যাবে।')) Object.assign(bill, fresh());
}

function keys(e) {
    if (state.dialog || last.value) return;
    if (e.key === 'F2') search.value.focus();
    else if (e.key === 'F4') picker.value.focus();
    else if (e.key === 'F8') hold();
    else if (e.key === 'F9') pay(accounts.value[0]?.id, total.value);
    else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) save();
    else return;
    e.preventDefault();
}
onMounted(() => { window.addEventListener('keydown', keys); load(); });
onBeforeUnmount(() => window.removeEventListener('keydown', keys));
</script>

<template>
    <div class="pos">
        <div style="display: flex; flex-direction: column; gap: 12px; min-width: 0">
            <div class="tools">
                <input ref="search" v-model="q" class="grow" type="search" placeholder="পণ্য খুঁজুন (F2)" aria-label="পণ্য খুঁজুন" @keydown.enter.prevent="enter" />
                <select v-if="warehouses.length > 1" v-model.number="state.warehouse" aria-label="গুদাম">
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
                <label class="field check"><input v-model="bill.wholesale" type="checkbox" /> পাইকারি দাম</label>
            </div>
            <div v-if="!state.user.warehouse_ids.length" class="card amber">আপনাকে কোনো গুদাম দেওয়া হয়নি। মালিককে বলুন স্টাফ তালিকা থেকে গুদাম বেছে দিতে।</div>
            <div v-if="!variants.length" class="empty">কোনো পণ্য নেই। আগে পণ্য যোগ করুন।</div>
            <div class="tiles">
                <button v-for="v in shown" :key="v.id" type="button" class="tile" :class="{ in: count(v.id) !== undefined }" :style="{ opacity: stockOf(v) > 0 ? 1 : 0.5 }" @click="add(v)">
                    <span>{{ v.product }} · {{ v.label }}</span>
                    <b>{{ money(listPrice(v)) }}<span v-if="v.kind === 'loose'" class="small">/কেজি</span></b>
                    <span class="small" :class="stockOf(v) > 0 ? 'muted' : 'red'">স্টক {{ qty(stockOf(v)) }} {{ unit(v.kind) }}</span>
                </button>
            </div>
        </div>

        <div ref="cartBox" class="card cart">
            <PartyPicker ref="picker" v-model="bill.party" placeholder="নগদ ক্রেতা — কাস্টমার খুঁজুন (F4)" />
            <div v-if="!bill.items.length" class="empty">বাম পাশ থেকে পণ্য বাছুন</div>
            <div v-for="(l, i) in bill.items" :key="l.variant_id" class="item">
                <div class="tools" style="justify-content: space-between">
                    <b>{{ l.name }}</b>
                    <button type="button" class="link red" :aria-label="`${l.name} বাদ দিন`" @click="bill.items.splice(i, 1)">✕</button>
                </div>
                <div class="inputs">
                    <div v-if="l.kind === 'pack'" class="stepper">
                        <button type="button" aria-label="কমান" @click="step(l, -1)">−</button>
                        <input v-model="l.qty" type="number" inputmode="numeric" min="1" step="1" aria-label="পরিমাণ" />
                        <button type="button" aria-label="বাড়ান" @click="step(l, 1)">+</button>
                    </div>
                    <label v-else class="field small">কেজি<input v-model="l.qty" type="number" inputmode="decimal" step="any" min="0" @input="byQty(l)" /></label>
                    <label class="field small">দর<input v-model="l.price" type="number" inputmode="decimal" step="any" min="0" :disabled="!can('price_change')" @input="l.kind === 'loose' && byQty(l)" /></label>
                    <label v-if="l.kind === 'loose'" class="field small">টাকা<input v-model="l.amount" type="number" inputmode="decimal" step="any" min="0" @input="byAmount(l)" /></label>
                    <div v-else class="right" style="align-self: center"><b>{{ money(lineTotal(l)) }}</b></div>
                </div>
                <span v-if="Number(l.qty) > l.stock" class="err">গুদামে আছে {{ qty(l.stock) }} {{ unit(l.kind) }}</span>
            </div>

            <template v-if="bill.items.length">
                <div class="form" style="grid-template-columns: 1fr 1fr">
                    <label class="field">ছাড় (৳)<input v-model="bill.discount" type="number" inputmode="decimal" step="any" min="0" /></label>
                    <label class="field">ভাড়া/অন্যান্য (৳)<input v-model="bill.extra" type="number" inputmode="decimal" step="any" min="0" /></label>
                </div>
                <div>
                    <div class="line"><span>পণ্যের দাম</span><span>{{ money(subtotal) }}</span></div>
                    <div class="line total"><span>মোট</span><span>{{ money(total) }}</span></div>
                </div>
                <div class="tools">
                    <button v-for="a in accounts" :key="a.id" type="button" class="sm" :class="{ pri: tendered.length === 1 && tendered[0].account_id === a.id }" @click="pay(a.id, total)">{{ a.name }}-এ পুরো</button>
                    <button v-if="bill.party" type="button" class="sm" :class="{ pri: !bill.payments.length }" @click="bill.payments = []">পুরো বাকি</button>
                </div>
                <div v-for="(p, i) in bill.payments" :key="i" class="tools" style="flex-wrap: nowrap">
                    <select v-model.number="p.account_id" style="width: 130px" aria-label="মাধ্যম"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                    <input v-model="p.amount" type="number" inputmode="decimal" step="any" min="0" class="grow" aria-label="জমা টাকা" />
                    <button type="button" class="sm" aria-label="বাদ দিন" @click="bill.payments.splice(i, 1)">✕</button>
                </div>
                <button type="button" class="link" @click="addPayment">+ টাকা জমা / আরেকটি মাধ্যম</button>
                <div>
                    <div v-if="due" class="line total red"><span>বাকি</span><span>{{ money(due) }}</span></div>
                    <label v-if="over && bill.party?.balance > 0" class="field check"><input v-model="bill.toDue" type="checkbox" /> বাড়তি টাকা আগের বকেয়ায় জমা ({{ money(Math.min(over, bill.party.balance)) }})</label>
                    <div v-if="change" class="line total green"><span>ফেরত দিন</span><span>{{ money(change) }}</span></div>
                </div>
                <div class="form" style="grid-template-columns: 1fr 1fr">
                    <label class="field">তারিখ<input v-model="bill.date" type="date" :max="today()" /></label>
                    <label class="field">নোট<input v-model="bill.note" maxlength="250" /></label>
                </div>
                <label v-if="state.app.sms_enabled && bill.party" class="field check"><input v-model="bill.sms" type="checkbox" /> কাস্টমারকে SMS (নিয়ম অনুযায়ী)</label>
                <span v-if="problem" class="err">{{ problem }}</span>
                <button type="button" class="pri" style="min-height: 52px; font-size: 18px" :disabled="saving || !!problem" @click="save()">{{ saving ? 'সেভ হচ্ছে…' : `বিক্রি সেভ করুন · ${money(total)}` }}</button>
                <div class="tools">
                    <button type="button" class="grow" :disabled="saving || !!problem" @click="save(true)">সেভ ও প্রিন্ট</button>
                    <button type="button" @click="hold">হোল্ড (F8)</button>
                    <button type="button" class="danger" @click="clear">খালি</button>
                </div>
            </template>
        </div>
    </div>

    <div v-if="bill.items.length" class="posbar">
        <span>{{ bill.items.length }}টি পণ্য · <b>{{ money(total) }}</b></span>
        <button type="button" class="pri" @click="cartBox.scrollIntoView({ behavior: 'smooth' })">বিল দেখুন</button>
    </div>

    <Modal v-if="last" title="বিক্রি সেভ হয়েছে" @close="last = null">
        <div>
            <div class="line"><span>মেমো</span><b>{{ last.id }}</b></div>
            <div class="line"><span>মোট</span><b>{{ money(last.total) }}</b></div>
            <div v-if="last.due" class="line red"><span>বাকি</span><b>{{ money(last.due) }}</b></div>
            <div v-if="last.change" class="line total green"><span>ফেরত দিন</span><b>{{ money(last.change) }}</b></div>
        </div>
        <div class="tools end">
            <router-link class="btn" :to="`/memo/${last.id}`">মেমো দেখুন / প্রিন্ট</router-link>
            <button type="button" class="pri" autofocus @click="last = null">পরের বিক্রি</button>
        </div>
    </Modal>
</template>
