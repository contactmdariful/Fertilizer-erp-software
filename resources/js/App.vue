<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post } from './api';
import FormDialog from './components/FormDialog.vue';
import GlobalSearch from './components/GlobalSearch.vue';
import { loadMe, menu } from './router';
import { can, setToken, state } from './store';

const route = useRoute();
const router = useRouter();
const open = ref(false);
const bell = ref(false);
const alerts = ref([]);
const expanded = reactive({});

const groups = computed(() =>
    state.user ? menu.map((g) => ({ ...g, items: g.items.filter((i) => !i[3] || i[3]()) })).filter((g) => g.items.length) : [],
);
const current = computed(() => groups.value.find((g) => g.items.some((i) => i[0] === route.path))?.label);
const roles = { owner: 'মালিক', manager: 'ম্যানেজার', seller: 'বিক্রেতা' };
const isOpen = (g) => expanded[g.label] ?? current.value === g.label;
const toggle = (g) => (expanded[g.label] = !isOpen(g));

async function loadAlerts() {
    if (state.user && !state.user.must_change_password) alerts.value = await get('alerts', {}, { quiet: true }).catch(() => []);
}
watch(() => route.fullPath, () => {
    open.value = false;
    bell.value = false;
    if (current.value) expanded[current.value] = true;
    window.scrollTo(0, 0);
    loadAlerts();
});
watch(() => state.user?.id, loadAlerts);
watch(() => state.warehouse, (w) => localStorage.setItem('warehouse', w));

async function logout() {
    await post('logout').catch(() => {});
    setToken('');
    state.user = null;
    router.push('/login');
}
const retry = () => loadMe().then(() => router.replace(route.fullPath));

const bottom = computed(() => [
    ['/', 'হোম', 'home'],
    can('sell') ? ['/pos', 'বিক্রি', 'sale'] : ['/sales', 'বিল', 'list'],
    ['/stock', 'স্টক', 'box'],
    can('sell') || can('money') || can('reports') ? ['/dues', 'বকেয়া', 'clock'] : ['/profile', 'প্রোফাইল', 'user'],
]);
</script>

<template>
    <div v-if="state.busy" class="loading"></div>
    <router-view v-if="route.meta.public" />
    <div v-else-if="state.user" class="app">
        <nav class="side" :class="{ open }" aria-label="মেনু">
            <div class="brand">
                <span class="logo"><Icon name="bag" :size="22" /></span>
                <span><b>{{ state.app.shop_name }}</b><small>সার ব্যবসার হিসাব</small></span>
            </div>
            <template v-for="g in groups" :key="g.label">
                <router-link v-if="g.items.length === 1" :to="g.items[0][0]" class="nav" :class="{ on: current === g.label }">
                    <Icon :name="g.icon" :size="19" /><span>{{ g.label }}</span>
                </router-link>
                <template v-else>
                    <button type="button" class="nav" :class="{ on: current === g.label }" :aria-expanded="isOpen(g)" @click="toggle(g)">
                        <Icon :name="g.icon" :size="19" /><span>{{ g.label }}</span><Icon name="down2" :size="15" class="arrow" :class="{ up: isOpen(g) }" />
                    </button>
                    <div v-if="isOpen(g)" class="sub">
                        <router-link v-for="i in g.items" :key="i[0]" :to="i[0]" :class="{ here: route.path === i[0] }"><Icon :name="i[5]" :size="16" /><span>{{ i[1] }}</span></router-link>
                    </div>
                </template>
            </template>
            <button type="button" class="nav" @click="logout"><Icon name="logout" :size="19" /><span>বের হয়ে যান</span></button>
        </nav>
        <div class="main" @click="open = false; bell = false">
            <header class="top">
                <button type="button" class="icon-btn menu-btn" aria-label="মেনু খুলুন" @click.stop="open = !open"><Icon name="menu" :size="20" /></button>
                <div class="title" :class="{ home: route.path === '/' }">
                    <h1>{{ route.path === '/' ? state.app.shop_name : route.meta.title }}</h1>
                    <small v-if="route.meta.sub">{{ route.meta.sub }}</small>
                </div>
                <GlobalSearch />
                <div id="top-tools" class="tools"></div>
                <router-link v-if="can('sell') && route.path !== '/pos'" class="btn pri new-sale" to="/pos"><Icon name="plus" />নতুন বিক্রি</router-link>
                <div class="bell">
                    <button type="button" class="icon-btn" :aria-label="`নোটিফিকেশন ${alerts.length}`" @click.stop="bell = !bell"><Icon name="bell" :size="20" /><i v-if="alerts.length">{{ alerts.length }}</i></button>
                    <div v-if="bell" class="drop" @click.stop>
                        <router-link v-for="a in alerts" :key="a.text" :to="a.to"><span class="chip amber"><Icon name="bell" /></span><b>{{ a.text }}</b></router-link>
                        <div v-if="!alerts.length" class="muted" style="padding: 10px">নতুন কোনো নোটিফিকেশন নেই</div>
                    </div>
                </div>
                <router-link to="/profile" class="who" aria-label="আমার প্রোফাইল">
                    <span class="avatar">{{ state.user.name.slice(0, 1) }}</span>
                    <span><b>{{ state.user.name }}</b><small>{{ roles[state.user.role] }}</small></span>
                </router-link>
            </header>
            <main class="content"><router-view :key="route.path" /></main>
        </div>
        <nav class="bottom" aria-label="দ্রুত মেনু">
            <router-link v-for="b in bottom" :key="b[0]" :to="b[0]" :class="{ on: route.path === b[0] }"><Icon :name="b[2]" :size="21" /><span>{{ b[1] }}</span></router-link>
            <button type="button" @click.stop="open = !open"><Icon name="menu" :size="21" /><span>মেনু</span></button>
        </nav>
    </div>
    <div v-else class="empty" style="padding-top: 20vh">
        <p>সার্ভারের সাথে যোগাযোগ হচ্ছে…</p>
        <button type="button" style="margin-top: 12px" @click="retry">আবার চেষ্টা করুন</button>
    </div>
    <FormDialog />
    <div v-if="state.toast" class="toast" :class="{ bad: state.toast.bad }" role="status">{{ state.toast.text }}</div>
</template>
