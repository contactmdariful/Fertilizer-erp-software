<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { get } from '../api';
import { can, state } from '../store';
import { daysAgo, money, monthStart, qty, today } from '../util';

const data = ref(null);
const warehouses = ref([]);
const warehouse = ref('');
const period = ref('today');
const ranges = { today: ['আজ', () => [today(), today()]], yesterday: ['গতকাল', () => [daysAgo(1), daysAgo(1)]], week: ['7 দিন', () => [daysAgo(6), today()]], month: ['এই মাস', () => [monthStart(), today()]] };

async function load() {
    const [from, to] = ranges[period.value][1]();
    data.value = await get('dashboard', { from, to, warehouse_id: warehouse.value });
}
watch([warehouse, period], load);
onMounted(async () => {
    load();
    warehouses.value = await get('warehouses');
});

const cards = computed(() => {
    const c = data.value.cards;
    const label = ranges[period.value][0];
    return [
        [`${label} বিক্রি`, money(c.sales), '/sales', ''],
        ['বিল সংখ্যা', c.bills, '/sales', ''],
        [`${label} আদায়`, money(c.collection), '/collections', 'green'],
        [`${label} নতুন বাকি`, money(c.due_new), '/sales', 'amber'],
        ['কাস্টমারের কাছে পাবেন', money(c.customer_due), '/dues', 'red'],
        c.supplier_due !== undefined && ['সাপ্লায়ার পাবেন', money(c.supplier_due), '/payables', 'amber'],
        c.cash !== undefined && ['হাতে ও ব্যাংকে টাকা', money(c.cash), '/accounts', ''],
        c.profit !== undefined && [`${label} নিট লাভ`, money(c.profit), '/reports', c.profit < 0 ? 'red' : 'green'],
    ].filter(Boolean);
});
const peak = computed(() => Math.max(1, ...data.value.chart.map((d) => d.value)));
</script>

<template>
    <div class="tools">
        <div class="tabs">
            <button v-for="(r, key) in ranges" :key="key" type="button" class="sm" :class="{ on: period === key }" @click="period = key">{{ r[0] }}</button>
        </div>
        <select v-if="warehouses.length > 1" v-model="warehouse" aria-label="গুদাম">
            <option value="">সব গুদাম</option>
            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
        </select>
    </div>
    <div class="tools">
        <router-link v-if="can('sell')" class="btn pri" to="/pos">+ নতুন বিক্রি</router-link>
        <router-link v-if="can('purchase')" class="btn" to="/purchase">+ নতুন কেনা</router-link>
        <router-link v-if="can('sell') || can('money')" class="btn" to="/dues">বকেয়া আদায়</router-link>
        <router-link v-if="can('money')" class="btn" to="/expenses">খরচ লিখুন</router-link>
    </div>
    <div v-if="!data" class="empty">লোড হচ্ছে…</div>
    <template v-else>
        <router-link v-if="data.pending_transfers" to="/transfers" class="card amber">{{ data.pending_transfers }}টি স্থানান্তর গ্রহণের অপেক্ষায় আছে →</router-link>
        <div class="stats">
            <router-link v-for="c in cards" :key="c[0]" :to="c[2]" class="card stat"><span>{{ c[0] }}</span><b :class="c[3]">{{ c[1] }}</b></router-link>
        </div>
        <div class="row">
            <section class="card" style="flex-grow: 2">
                <h2>শেষ 14 দিনের বিক্রি</h2>
                <div class="bars">
                    <div v-for="d in data.chart" :key="d.label" :title="`${d.label}: ${money(d.value)}`">
                        <i :style="{ height: `${(d.value / peak) * 85}%` }"></i>{{ d.label.slice(0, 2) }}
                    </div>
                </div>
            </section>
            <section class="card">
                <h2>গুদামে স্টক</h2>
                <div v-for="s in data.stock" :key="s.name" class="line"><span>{{ s.name }}</span><b>{{ qty(s.tons) }} টন</b></div>
            </section>
        </div>
        <div class="row">
            <section class="card">
                <h2>বেশি বিক্রি</h2>
                <div v-if="!data.top.length" class="empty">এই সময়ে বিক্রি নেই</div>
                <div v-for="t in data.top" :key="t.name" class="line"><span>{{ t.name }}<br /><span class="muted small">{{ t.qty }}</span></span><b>{{ money(t.total) }}</b></div>
            </section>
            <section class="card">
                <h2>কম স্টক</h2>
                <div v-if="!data.low.length" class="empty">সব পণ্য যথেষ্ট আছে</div>
                <div v-for="l in data.low" :key="l[0]" class="line"><span>{{ l[0] }}</span><span class="tag r">{{ qty(l[1]) }} {{ l[3] }}</span></div>
            </section>
            <section class="card">
                <h2>30 দিনের পুরনো বকেয়া</h2>
                <div v-if="!data.old_dues.length" class="empty">পুরনো বকেয়া নেই</div>
                <router-link v-for="o in data.old_dues" :key="o.id" :to="`/party/${o.id}`" class="line" style="color: inherit"><span>{{ o.name }}<br /><span class="muted small">{{ o.mobile }}</span></span><b class="red">{{ money(o.old) }}</b></router-link>
            </section>
        </div>
        <section class="card">
            <h2>সর্বশেষ বিল</h2>
            <div v-if="!data.recent.length" class="empty">এখনো কোনো বিল নেই</div>
            <router-link v-for="r in data.recent" :key="r.id" :to="`/memo/${r.id}`" class="line" style="color: inherit">
                <span>মেমো {{ r.id }} · {{ r.customer }}<br /><span class="muted small">{{ r.time }}</span></span>
                <span class="right">
                    <b>{{ money(r.total) }}</b><br />
                    <span v-if="r.status === 'void'" class="tag">বাতিল</span><span v-else-if="r.due > 0" class="tag r">বাকি {{ money(r.due) }}</span><span v-else class="tag g">পরিশোধ</span>
                </span>
            </router-link>
        </section>
    </template>
</template>
