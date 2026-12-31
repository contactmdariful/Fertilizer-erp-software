<script setup>
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get } from '../api';
import { can } from '../store';
import { money } from '../util';

const router = useRouter();
const route = useRoute();
const q = ref('');
const found = ref([]);
const open = ref(false);
let timer;
let sequence = 0;
let variants = null;

async function search() {
    const text = q.value.trim().toLowerCase();
    const mine = ++sequence;
    if (!text) return (found.value = []);
    const quiet = (p) => p.catch(() => null);
    const people = (type) => quiet(get('parties', { type, q: text, per_page: 5 }, { quiet: true }));
    variants ||= (await quiet(get('variants', {}, { quiet: true }))) || [];
    const [c, s] = await Promise.all([
        can('sell') || can('money') || can('reports') ? people('customer') : null,
        can('purchase') || can('money') || can('reports') ? people('supplier') : null,
    ]);
    if (mine !== sequence) return;
    const party = (kind, icon) => (p) => ({ key: kind + p.id, icon, title: p.name, note: `${kind} · ${p.mobile || ''}`, extra: p.balance > 0 ? money(p.balance) : '', to: `/party/${p.id}` });
    found.value = [
        ...(/^\d{1,7}$/.test(text) ? [{ key: 'memo', icon: 'sale', title: `মেমো ${text}`, note: 'বিলটি খুলুন', to: `/memo/${text}` }] : []),
        ...(c?.data || []).map(party('কাস্টমার', 'users')),
        ...(s?.data || []).map(party('সাপ্লায়ার', 'truck')),
        ...variants.filter((v) => `${v.product} ${v.brand || ''} ${v.label}`.toLowerCase().includes(text)).slice(0, 5)
            .map((v) => ({ key: 'v' + v.id, icon: 'bag', title: `${v.product} · ${v.label}`, note: 'পণ্য · স্টক দেখুন', extra: money(v.sale_price), to: '/stock' })),
    ];
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(search, 250); });
watch(() => route.fullPath, () => { q.value = ''; open.value = false; variants = null; });

function go(item) {
    if (!item) return;
    q.value = '';
    open.value = false;
    router.push(item.to);
}
</script>

<template>
    <div class="search">
        <label class="search-box">
            <Icon name="search" />
            <input v-model="q" type="search" aria-label="সবখানে খুঁজুন" placeholder="কাস্টমার, মেমো বা পণ্য খুঁজুন" @focus="open = true" @blur="open = false" @keydown.enter.prevent="go(found[0])" />
        </label>
        <div v-if="open && q.trim()" class="drop" @mousedown.prevent>
            <button v-for="f in found" :key="f.key" type="button" @click="go(f)">
                <span class="chip teal"><Icon :name="f.icon" /></span>
                <span class="grow"><b>{{ f.title }}</b><small>{{ f.note }}</small></span>
                <span v-if="f.extra" class="small">{{ f.extra }}</span>
            </button>
            <div v-if="!found.length" class="muted" style="padding: 10px">কিছু পাওয়া যায়নি</div>
        </div>
    </div>
</template>
