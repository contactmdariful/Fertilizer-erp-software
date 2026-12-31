<script setup>
import { computed, onMounted, ref } from 'vue';
import { get, post } from '../api';
import { menu } from '../router';
import { isOwner, state, toast } from '../store';

const cards = {
    '/settings/shop': ['teal', 'নাম, ঠিকানা, মোবাইল'],
    '/settings/memo': ['blue', 'কাগজের মাপ ও নিচের লেখা'],
    '/warehouses': ['amber', 'গুদাম যোগ ও বদল'],
    '/staff': ['teal', 'নতুন স্টাফ, পাসওয়ার্ড, অনুমতি'],
    '/activity': ['blue', 'কে কখন কী করলেন'],
    '/profile': ['amber', 'মোবাইল, ইমেইল ও পাসওয়ার্ড'],
    '/sms/settings': ['teal', 'Bulk SMS BD সংযোগ'],
    '/sms/rules': ['blue', 'কোন কাজে কী লেখা যাবে'],
    '/sms': ['amber', 'নিজে লিখে পাঠান'],
    '/sms/log': ['coral', 'পাঠানো ও ব্যর্থ বার্তা'],
    '/accounts': ['teal', 'ক্যাশ, বিকাশ, ব্যাংক'],
    '/settings/alerts': ['amber', 'বিক্রির লক্ষ্য ও বাকির সীমা'],
    '/backup': ['coral', 'ডাটা রাখুন, পুরনো হিসাব আনুন'],
};
const layout = [
    ['দোকান', ['/settings/shop', '/settings/memo', '/warehouses']],
    ['স্টাফ', ['/staff', '/activity', '/profile']],
    ['SMS', ['/sms/settings', '/sms/rules', '/sms', '/sms/log']],
    ['হিসাব ও নিরাপত্তা', ['/accounts', '/settings/alerts', '/backup']],
];
const all = menu.flatMap((g) => g.items);
const groups = computed(() =>
    layout
        .map(([title, paths]) => ({ title, items: paths.map((p) => all.find((i) => i[0] === p)).filter((i) => !i[3] || i[3]()) }))
        .filter((g) => g.items.length),
);

const sms = ref(null);
onMounted(async () => {
    if (isOwner()) sms.value = await get('settings/sms');
});
async function save() {
    try {
        await post('settings/sms', { enabled: sms.value.enabled, sender_id: sms.value.sender_id, api_key: '', events: sms.value.events });
        state.app.sms_enabled = sms.value.enabled;
        toast('সেভ হয়েছে');
    } catch (e) {
        sms.value = await get('settings/sms');
        if (!e.handled) throw e;
    }
}
</script>

<template>
    <div :class="sms ? 'hub' : ''">
        <div style="display: flex; flex-direction: column; gap: 18px; min-width: 0">
            <div v-for="g in groups" :key="g.title">
                <h2>{{ g.title }}</h2>
                <div class="cards">
                    <router-link v-for="i in g.items" :key="i[0]" :to="i[0]">
                        <span class="chip big" :class="cards[i[0]][0]"><Icon :name="i[5]" :size="23" /></span>
                        <span><b>{{ i[1] }}</b><small>{{ cards[i[0]][1] }}</small></span>
                    </router-link>
                </div>
            </div>
        </div>
        <section v-if="sms" class="card">
            <div class="head"><h2 style="margin: 0">SMS সেটিংস</h2><router-link to="/sms/settings">API</router-link></div>
            <label class="switch"><b>SMS চালু</b><input v-model="sms.enabled" type="checkbox" class="sw" @change="save" /></label>
            <label v-for="(e, key) in sms.events" :key="key" class="switch"><span>{{ e.label }}<small>{{ e.to }}</small></span><input v-model="e.on" type="checkbox" class="sw" @change="save" /></label>
            <router-link class="btn" to="/sms/rules" style="margin-top: 12px; width: 100%">বার্তার লেখা বদলান</router-link>
        </section>
    </div>
</template>
