<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { get } from '../api';
import { can, state } from '../store';
import { daysAgo, money, monthStart, qty, shortMoney, today } from '../util';

const data = ref(null);
const warehouses = ref([]);
const warehouse = ref('');
const period = ref('today');
const ranges = { today: ['আজ', () => [today(), today()]], yesterday: ['গতকাল', () => [daysAgo(1), daysAgo(1)]], week: ['7 দিন', () => [daysAgo(6), today()]], month: ['এই মাস', () => [monthStart(), today()]] };
const colors = ['#0F8C87', '#2F6FB2', '#E4604E', '#7A5AB5', '#C6CFDC'];

async function load() {
    const [from, to] = ranges[period.value][1]();
    data.value = await get('dashboard', { from, to, warehouse_id: warehouse.value });
}
watch([warehouse, period], load);
onMounted(async () => {
    load();
    warehouses.value = await get('warehouses');
});

const quick = computed(() => [
    can('sell') && ['/pos', 'নতুন বিক্রি', 'sale', 'teal'],
    can('purchase') && ['/purchase', 'নতুন কেনা', 'buy', 'blue'],
    (can('sell') || can('money')) && ['/dues', 'টাকা আদায়', 'down', 'teal'],
    can('money') && ['/expenses', 'খরচ লিখুন', 'coin', 'amber'],
    can('money') && ['/closing', 'দিন বন্ধ', 'lock', 'coral'],
    ['/stock', 'স্টক', 'box', 'blue', true],
    can('reports') && ['/reports', 'রিপোর্ট', 'chart', 'teal', true],
    (can('sell') || can('money') || can('reports')) && ['/customers', 'কাস্টমার', 'users', 'amber', true],
].filter(Boolean));

const change = computed(() => {
    const { sales, sales_previous: before } = data.value.cards;
    const versus = { today: 'গতকালের', yesterday: 'আগের দিনের', week: 'আগের 7 দিনের', month: 'আগের সমান সময়ের' }[period.value];
    if (!before) return [`${data.value.cards.bills}টি বিল`, 'muted'];
    const p = Math.round(((sales - before) / before) * 100);
    return [`${p >= 0 ? '▲' : '▼'} ${versus} চেয়ে ${Math.abs(p)}% ${p >= 0 ? 'বেশি' : 'কম'}`, p >= 0 ? 'green' : 'red'];
});

const kpis = computed(() => {
    const c = data.value.cards;
    const label = ranges[period.value][0];
    return [
        { t: `${label} বিক্রি`, v: money(c.sales), s: change.value[0], sc: change.value[1], to: '/sales', icon: 'sale', c: '#0F8C87' },
        { t: `${label} আদায়`, v: money(c.collection), s: `নতুন বাকি ${money(c.due_new)}`, sc: c.due_new > 0 ? 'amber' : 'muted', to: can('sell') || can('money') ? '/collections' : '/sales', icon: 'cash', c: '#2F6FB2' },
        { t: 'কাস্টমারের কাছে পাবেন', v: money(c.customer_due), s: `${data.value.due_count} জনের বাকি`, sc: 'red', to: '/dues', icon: 'addUser', c: '#D9534A' },
        c.profit !== undefined
            ? { t: `${label} নিট লাভ`, v: money(c.profit), s: 'খরচ বাদে', sc: c.profit < 0 ? 'red' : 'muted', to: can('reports') ? '/reports/profit' : '/sales', icon: 'trend', c: '#0C2341' }
            : { t: `${label} বিল`, v: c.bills, s: 'টি', sc: 'muted', to: '/sales', icon: 'list', c: '#0C2341' },
    ];
});

const totalTons = computed(() => data.value.stock.reduce((s, w) => s + w.tons, 0));
const flow = computed(() => {
    const d = data.value;
    const c = d.cards;
    return [
        d.bought && { t: 'কেনা', n: `${d.bought.count}টি চালান`, v: money(d.bought.total), c: '#0C2341', to: '/purchases', rows: d.bought.rows.map((r) => [r.name, money(r.total)]) },
        { t: 'স্টকে', n: `${d.stock.length}টি গুদাম`, v: `${qty(Math.round(totalTons.value * 100) / 100)} টন`, c: '#2F6FB2', to: '/stock', rows: d.stock.slice(0, 3).map((s) => [s.name, `${qty(s.tons)} টন`]) },
        { t: 'বিক্রি', n: `${c.bills}টি বিল`, v: money(c.sales), c: '#0B7B78', to: '/sales', rows: d.top.slice(0, 3).map((t) => [t.name, t.qty]) },
        { t: 'আদায়', n: 'হাতে ও অ্যাকাউন্টে', v: money(c.collection), c: '#C2483B', to: can('money') || can('reports') ? '/accounts' : '/sales', rows: [...d.by_account.slice(0, 2).map((a) => [a.name, money(a.total)]), ['নতুন বাকি', money(c.due_new)]] },
    ].filter(Boolean);
});

const goal = computed(() => {
    const m = data.value.month;
    if (!m?.target) return null;
    const percent = Math.max(0, Math.round((m.sales / m.target) * 100));
    return { ...m, percent, dash: (Math.min(percent, 100) / 100) * 283, left: Math.max(0, m.target - m.sales) };
});
const monthName = new Intl.DateTimeFormat('bn-BD', { month: 'long' }).format(new Date());

const donut = computed(() => {
    const list = data.value.by_product.slice(0, 4).map((p) => ({ ...p }));
    const rest = data.value.by_product.slice(4).reduce((s, p) => s + p.tons, 0);
    if (rest > 0) list.push({ name: 'অন্যান্য', tons: Math.round(rest * 1000) / 1000 });
    const total = list.reduce((s, p) => s + p.tons, 0);
    let used = 0;
    return {
        total: Math.round(total * 100) / 100,
        list: list.map((p, i) => {
            const share = total ? (p.tons / total) * 100 : 0;
            const slice = { ...p, color: colors[i], dash: `${share} ${100 - share}`, offset: -used };
            used += share;
            return slice;
        }),
    };
});

const staffPeak = computed(() => Math.max(1, ...data.value.staff.map((s) => s.total)));

const trend = computed(() => {
    const days = data.value.chart;
    const peak = Math.max(1, ...days.flatMap((d) => [d.value, d.collected]));
    const path = (key) => days.map((d, i) => `${i ? 'L' : 'M'}${(i * 1100) / (days.length - 1)} ${160 - (Math.max(0, d[key]) / peak) * 145}`).join(' ');
    return { sales: path('value'), collected: path('collected'), area: `${path('value')} L1100 170 L0 170z`, peak };
});

const why = (r) => (r.over ? 'বাকির সীমা পার' : r.old > 0 ? `${money(r.old)} 30 দিনের পুরনো` : r.mobile || 'বাকি আছে');
</script>

<template>
    <div class="hello">
        <div>
            <h1>আসসালামু আলাইকুম, {{ state.user.name }}</h1>
            <div class="muted">{{ period === 'today' ? 'আজকের' : ranges[period][0] + ' সময়ের' }} দোকানের অবস্থা এক নজরে</div>
        </div>
        <div class="tools">
            <select v-if="warehouses.length > 1" v-model="warehouse" aria-label="গুদাম" style="width: auto">
                <option value="">সব গুদাম</option>
                <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
            </select>
            <div class="period">
                <button v-for="(r, key) in ranges" :key="key" type="button" :class="{ on: period === key }" @click="period = key">{{ r[0] }}</button>
            </div>
        </div>
    </div>

    <div class="quick">
        <router-link v-for="q in quick" :key="q[0]" :to="q[0]" :class="{ 'phone-only': q[4] }"><span class="chip" :class="q[3]"><Icon :name="q[2]" :size="19" /></span>{{ q[1] }}</router-link>
    </div>

    <div v-if="!data" class="empty">লোড হচ্ছে…</div>
    <template v-else>
        <router-link v-if="data.pending_transfers" to="/transfers" class="card amber">{{ data.pending_transfers }}টি স্থানান্তর গ্রহণের অপেক্ষায় আছে →</router-link>

        <div class="kpis">
            <router-link v-for="k in kpis" :key="k.t" :to="k.to" class="card kpi">
                <span class="dot" :style="{ background: k.c }"><Icon :name="k.icon" :size="23" :stroke="2" /></span>
                <span><span class="muted">{{ k.t }}</span><span class="v">{{ k.v }}</span><span class="s" :class="k.sc">{{ k.s }}</span></span>
            </router-link>
        </div>

        <div :class="data.month ? 'split' : ''">
            <section class="card">
                <div class="head"><h2>সার ও টাকার প্রবাহ</h2><router-link v-if="can('reports')" to="/reports">রিপোর্ট দেখুন</router-link></div>
                <div class="flow" :style="flow.length < 4 ? { gridTemplateColumns: `repeat(${flow.length}, minmax(0, 1fr))` } : null">
                    <router-link v-for="f in flow" :key="f.t" :to="f.to">
                        <span class="arrowhead" :style="{ background: f.c }"><b>{{ f.t }}</b><span class="small">{{ f.n }}</span></span>
                        <strong>{{ f.v }}</strong>
                        <span v-for="r in f.rows" :key="r[0]" class="r"><i :style="{ background: f.c }"></i><span>{{ r[0] }}<small>{{ r[1] }}</small></span></span>
                    </router-link>
                </div>
            </section>
            <section v-if="data.month" class="card">
                <div class="head"><h2>মাসের বিক্রি লক্ষ্য</h2><span class="muted">{{ monthName }}</span></div>
                <template v-if="goal">
                    <svg class="gauge" width="220" height="128" viewBox="0 0 220 128" role="img" :aria-label="`লক্ষ্যের ${goal.percent} শতাংশ পূরণ`">
                        <path d="M20 110a90 90 0 0 1 180 0" fill="none" stroke="#E7ECF3" stroke-width="20" />
                        <path d="M20 110a90 90 0 0 1 180 0" fill="none" stroke="#0F8C87" stroke-width="20" :stroke-dasharray="`${goal.dash} 283`" />
                        <text x="110" y="100" text-anchor="middle" font-size="34" font-weight="700" fill="#10213A">{{ goal.percent }}%</text>
                        <text x="110" y="122" text-anchor="middle" font-size="13" fill="#56657D">পূরণ হয়েছে</text>
                    </svg>
                    <div class="trio">
                        <div><small>লক্ষ্য</small><b>{{ shortMoney(goal.target) }}</b></div>
                        <div><small>হয়েছে</small><b class="green">{{ shortMoney(goal.sales) }}</b></div>
                        <div><small>বাকি</small><b class="red">{{ shortMoney(goal.left) }}</b></div>
                    </div>
                </template>
                <div v-else class="empty">
                    <p>এই মাসে বিক্রি {{ money(data.month.sales) }}</p>
                    <router-link v-if="state.user.role === 'owner'" class="btn" to="/settings/alerts" style="margin-top: 12px">লক্ষ্য ঠিক করুন</router-link>
                </div>
            </section>
        </div>

        <div class="thirds">
            <section class="card">
                <div class="head"><h2>গুদামের স্টক</h2><router-link to="/stock">সব দেখুন</router-link></div>
                <div v-if="!donut.list.length" class="empty">স্টকে কিছু নেই</div>
                <div v-else class="donut">
                    <svg width="140" height="140" viewBox="0 0 42 42" role="img" :aria-label="`মোট ${donut.total} টন স্টক`">
                        <g fill="none" stroke-width="6" transform="rotate(-90 21 21)">
                            <circle v-for="p in donut.list" :key="p.name" cx="21" cy="21" r="15.915" :stroke="p.color" :stroke-dasharray="p.dash" :stroke-dashoffset="p.offset" />
                        </g>
                        <text x="21" y="21" text-anchor="middle" font-size="5.5" font-weight="700" fill="#10213A">{{ qty(donut.total) }} টন</text>
                        <text x="21" y="26.5" text-anchor="middle" font-size="3.4" fill="#56657D">মোট স্টক</text>
                    </svg>
                    <div>
                        <div v-for="p in donut.list" :key="p.name" class="legend"><i :style="{ background: p.color }"></i><span>{{ p.name }}</span><b>{{ qty(p.tons) }} টন</b></div>
                    </div>
                </div>
                <router-link v-for="l in data.low.slice(0, 2)" :key="l[0]" to="/stock" class="warn">কম স্টক: {{ l[0] }}, মাত্র {{ qty(l[1]) }} {{ l[3] }}</router-link>
            </section>

            <section v-if="data.staff.length || can('reports')" class="card">
                <div class="head"><h2>স্টাফের বিক্রি</h2><router-link v-if="state.user.role === 'owner'" to="/activity">সব দেখুন</router-link></div>
                <div v-if="!data.staff.length" class="empty">এই সময়ে বিক্রি নেই</div>
                <div v-for="s in data.staff" :key="s.name" class="person">
                    <span class="avatar">{{ s.name.slice(0, 1) }}</span>
                    <span class="grow">
                        <span style="display: flex; justify-content: space-between; gap: 8px"><span>{{ s.name }}</span><b>{{ money(s.total) }}</b></span>
                        <span class="meter" style="display: block"><i :style="{ width: `${(s.total / staffPeak) * 100}%` }"></i></span>
                    </span>
                </div>
            </section>

            <section class="card">
                <div class="head"><h2>বকেয়া আদায়ের তাগাদা</h2><router-link to="/dues">সব দেখুন</router-link></div>
                <div v-if="!data.reminders.length" class="empty">কোনো বাকি নেই</div>
                <div v-for="r in data.reminders" :key="r.id" class="person">
                    <router-link class="grow" :to="`/party/${r.id}`"><b>{{ r.name }}</b><small>{{ why(r) }}</small></router-link>
                    <b class="red">{{ money(r.due) }}</b>
                    <a v-if="r.mobile" class="call" :href="`tel:${r.mobile}`" :aria-label="`${r.name}-কে ফোন করুন`"><Icon name="phone" :stroke="2" /></a>
                </div>
            </section>
        </div>

        <section class="card">
            <div class="head" style="flex-wrap: wrap">
                <h2 style="flex: 1">বিক্রি ও আদায়, শেষ 14 দিন</h2>
                <span class="green"><b>━ বিক্রি</b></span><span style="color: #2f6fb2"><b>┅ আদায়</b></span>
            </div>
            <svg class="trendchart" viewBox="0 0 1100 170" preserveAspectRatio="none" role="img" :aria-label="`শেষ 14 দিনের বিক্রি ও আদায়, সর্বোচ্চ ${money(trend.peak)}`">
                <path d="M0 40h1100M0 90h1100M0 140h1100" stroke="#EDF0F5" fill="none" />
                <path :d="trend.area" fill="#E0F2F0" />
                <path :d="trend.sales" fill="none" stroke="#0F8C87" stroke-width="3" vector-effect="non-scaling-stroke" />
                <path :d="trend.collected" fill="none" stroke="#2F6FB2" stroke-width="2.5" stroke-dasharray="7 5" vector-effect="non-scaling-stroke" />
            </svg>
            <div class="axis"><span>{{ data.chart[0].label }}</span><span>{{ data.chart[6].label }}</span><span>{{ data.chart[13].label }}</span></div>
        </section>

        <section class="card">
            <div class="head"><h2>সর্বশেষ বিল</h2><router-link to="/sales">সব দেখুন</router-link></div>
            <div v-if="!data.recent.length" class="empty">এখনো কোনো বিল নেই</div>
            <router-link v-for="r in data.recent" :key="r.id" :to="`/memo/${r.id}`" class="person" style="color: inherit">
                <span class="chip teal"><Icon name="sale" /></span>
                <span class="grow">মেমো {{ r.id }} · {{ r.customer }}<small>{{ r.time }}</small></span>
                <span class="right">
                    <b>{{ money(r.total) }}</b><br />
                    <span v-if="r.status === 'void'" class="tag">বাতিল</span><span v-else-if="r.due > 0" class="tag r">বাকি {{ money(r.due) }}</span><span v-else class="tag g">পরিশোধ</span>
                </span>
            </router-link>
        </section>
    </template>
</template>
