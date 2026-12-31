<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { download, get } from '../api';
import PartyPicker from '../components/PartyPicker.vue';
import { can } from '../store';
import { daysAgo, monthStart, today } from '../util';

const props = defineProps({ only: Array });
const list = ref([]);
const warehouses = ref([]);
const group = ref('');
const key = ref('');
const from = ref(monthStart());
const to = ref(today());
const warehouse = ref('');
const party = ref(null);
const report = ref(null);

const groups = computed(() => [...new Set(list.value.map((r) => r.group))].filter((g) => !props.only || props.only.includes(g)));
const inGroup = computed(() => list.value.filter((r) => r.group === group.value));
const statement = computed(() => (key.value.startsWith('statement_') ? key.value.split('_')[1] : null));
const params = () => ({ from: from.value, to: to.value, warehouse_id: warehouse.value, party_id: statement.value ? party.value?.id : '' });
const presets = { 'আজ': () => [today(), today()], 'গতকাল': () => [daysAgo(1), daysAgo(1)], '7 দিন': () => [daysAgo(6), today()], 'এই মাস': () => [monthStart(), today()], 'এই বছর': () => [today().slice(0, 4) + '-01-01', today()] };
const preset = (name) => ([from.value, to.value] = presets[name]());

let sequence = 0;
async function load() {
    report.value = null;
    if (!key.value || (statement.value && !party.value)) return;
    const mine = ++sequence;
    const res = await get(`reports/${key.value}`, params());
    if (mine === sequence) report.value = res;
}
watch(group, () => (key.value = inGroup.value[0]?.key || ''));
watch(key, () => (party.value = null));
watch([key, from, to, warehouse, party], load);

onMounted(async () => {
    [list.value, warehouses.value] = await Promise.all([get('reports'), get('warehouses')]);
    group.value = groups.value[0];
});

const columns = computed(() => report.value.columns.map((c, i) => ({ key: i, label: c.label, type: c.type === 'date' ? 'text' : c.type })));
const save = (format) => download(`reports/${key.value}/${format}`, `${report.value.title}.${format}`, params());
const print = () => window.print();
const everything = () => download('reports/all.xlsx', 'সব হিসাব.xlsx', { from: from.value, to: to.value, warehouse_id: warehouse.value });
</script>

<template>
    <div v-if="groups.length > 1" class="tabs noprint">
        <button v-for="g in groups" :key="g" type="button" class="sm" :class="{ on: group === g }" @click="group = g">{{ g }}</button>
    </div>
    <div class="tools noprint">
        <select v-model="key" aria-label="রিপোর্ট"><option v-for="r in inGroup" :key="r.key" :value="r.key">{{ r.title }}</option></select>
        <input v-model="from" type="date" aria-label="শুরুর তারিখ" />
        <input v-model="to" type="date" aria-label="শেষ তারিখ" />
        <select v-if="warehouses.length > 1" v-model="warehouse" aria-label="গুদাম">
            <option value="">সব গুদাম</option>
            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
        </select>
    </div>
    <div class="tools noprint">
        <button v-for="(_, name) in presets" :key="name" type="button" class="sm" @click="preset(name)">{{ name }}</button>
    </div>
    <div v-if="statement" class="noprint" style="max-width: 420px">
        <PartyPicker :key="statement" v-model="party" :type="statement" />
    </div>
    <div class="tools end noprint">
        <template v-if="report && can('export')">
            <button type="button" class="pri" @click="save('pdf')">PDF</button>
            <button type="button" class="pri" @click="save('xlsx')">Excel</button>
        </template>
        <button v-if="report" type="button" @click="print">প্রিন্ট</button>
        <button v-if="can('export')" type="button" @click="everything">সব হিসাব একসাথে (Excel)</button>
    </div>
    <section v-if="report" class="card">
        <h2>{{ report.title }} <span class="muted small">{{ $u.date(report.from) }} – {{ $u.date(report.to) }}</span></h2>
        <Grid :columns="columns" :rows="report.rows" :total="report.total" empty="এই সময়ে কোনো তথ্য নেই" />
    </section>
    <div v-else class="card empty">{{ statement && !party ? 'উপরে নাম বাছুন' : 'লোড হচ্ছে…' }}</div>
</template>
