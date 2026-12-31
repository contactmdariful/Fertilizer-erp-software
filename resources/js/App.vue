<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { post } from './api';
import FormDialog from './components/FormDialog.vue';
import { loadMe, menu } from './router';
import { can, setToken, state } from './store';

const route = useRoute();
const router = useRouter();
const open = ref(false);

const groups = computed(() =>
    state.user ? menu.map((g) => ({ ...g, items: g.items.filter((i) => !i[3] || i[3]()) })).filter((g) => g.items.length) : [],
);
const current = computed(() => groups.value.find((g) => g.items.some((i) => i[0] === route.path))?.label);
watch(() => route.fullPath, () => { open.value = false; window.scrollTo(0, 0); });
watch(() => state.warehouse, (w) => localStorage.setItem('warehouse', w));

async function logout() {
    await post('logout').catch(() => {});
    setToken('');
    state.user = null;
    router.push('/login');
}
const retry = () => loadMe().then(() => router.replace(route.fullPath));

const bottom = computed(() => [
    ['/', 'হোম'],
    ['/stock', 'স্টক'],
    can('sell') ? ['/pos', 'বিক্রি'] : ['/sales', 'বিল'],
    can('sell') || can('money') || can('reports') ? ['/dues', 'বকেয়া'] : ['/profile', 'প্রোফাইল'],
]);
</script>

<template>
    <div v-if="state.busy" class="loading"></div>
    <router-view v-if="route.meta.public" />
    <div v-else-if="state.user" class="app">
        <nav class="side" :class="{ open }" aria-label="মেনু">
            <div class="brand">{{ state.app.shop_name }}</div>
            <template v-for="g in groups" :key="g.label">
                <router-link v-if="g.items.length === 1" :to="g.items[0][0]" :class="{ on: current === g.label }">{{ g.label }}</router-link>
                <template v-else>
                    <router-link :to="g.items[0][0]" :class="{ on: current === g.label }">{{ g.label }}</router-link>
                    <div v-if="current === g.label || open" class="sub">
                        <router-link v-for="i in g.items" :key="i[0]" :to="i[0]" :class="{ here: route.path === i[0] }">{{ i[1] }}</router-link>
                    </div>
                </template>
            </template>
            <a @click="logout">বের হয়ে যান</a>
        </nav>
        <div class="main" @click="open = false">
            <header class="top">
                <div class="tools">
                    <button type="button" class="menu-btn" aria-label="মেনু খুলুন" @click.stop="open = !open">☰</button>
                    <h1>{{ route.meta.title }}</h1>
                </div>
                <div id="top-tools" class="tools"></div>
            </header>
            <main class="content"><router-view :key="route.path" /></main>
        </div>
        <nav class="bottom" aria-label="দ্রুত মেনু">
            <router-link v-for="b in bottom" :key="b[0]" :to="b[0]" :class="{ on: route.path === b[0] }">{{ b[1] }}</router-link>
            <button type="button" @click.stop="open = !open">আরও</button>
        </nav>
    </div>
    <div v-else class="empty" style="padding-top: 20vh">
        <p>সার্ভারের সাথে যোগাযোগ হচ্ছে…</p>
        <button type="button" style="margin-top: 12px" @click="retry">আবার চেষ্টা করুন</button>
    </div>
    <FormDialog />
    <div v-if="state.toast" class="toast" :class="{ bad: state.toast.bad }" role="status">{{ state.toast.text }}</div>
</template>
