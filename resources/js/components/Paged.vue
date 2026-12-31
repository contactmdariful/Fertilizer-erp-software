<script setup>
import { onMounted, ref, watch } from 'vue';
import { get } from '../api';

// A server-paged table with loading and "next page" handling.
const props = defineProps({ url: String, params: { type: Object, default: () => ({}) }, columns: Array, actions: Function, rowClass: Function, empty: String });
const rows = ref(null);
const page = ref(1);
const last = ref(1);
let sequence = 0;

async function load(p = 1) {
    const mine = ++sequence;
    const res = await get(props.url, { ...props.params, page: p });
    if (mine !== sequence) return; // a newer search already replaced this one
    rows.value = res.data;
    page.value = res.current_page;
    last.value = res.last_page;
}

let timer;
watch(() => JSON.stringify([props.url, props.params]), () => { clearTimeout(timer); timer = setTimeout(() => load(1), 250); });
onMounted(load);
defineExpose({ reload: () => load(page.value) });
</script>

<template>
    <div v-if="rows === null" class="empty">লোড হচ্ছে…</div>
    <template v-else>
        <Grid :columns="columns" :rows="rows" :actions="actions" :row-class="rowClass" :empty="empty">
            <template v-for="(_, name) in $slots" :key="name" #[name]="slot"><slot :name="name" v-bind="slot" /></template>
        </Grid>
        <div v-if="last > 1" class="tools end" style="margin-top: 12px">
            <button type="button" class="sm" :disabled="page <= 1" @click="load(page - 1)">আগের</button>
            <span class="muted">{{ page }} / {{ last }}</span>
            <button type="button" class="sm" :disabled="page >= last" @click="load(page + 1)">পরের</button>
        </div>
    </template>
</template>
