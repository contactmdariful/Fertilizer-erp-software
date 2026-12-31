<script setup>
import { onMounted, ref } from 'vue';
import { download, formData, get, post } from '../api';
import { toast } from '../store';

const rows = ref([]);
const load = async () => (rows.value = await get('backups'));
onMounted(load);
async function make() {
    await post('backups');
    toast('ব্যাকআপ তৈরি হয়েছে');
    load();
}
async function upload(type, event) {
    const file = event.target.files[0];
    if (!file) return;
    try {
        const res = await post(`import/${type}`, formData({ file }));
        toast(`${res.added} জন যোগ হয়েছে${res.skipped ? `, ${res.skipped} জন আগে থেকেই ছিল` : ''}`);
    } finally {
        event.target.value = '';
    }
}
</script>

<template>
    <section class="card">
        <h2>ব্যাকআপ</h2>
        <p class="muted">প্রতি রাতে সার্ভারে আপনাআপনি ব্যাকআপ হয় (শেষ 14টি থাকে)। মাঝে মাঝে ডাউনলোড করে নিজের কাছে রাখুন।</p>
        <button type="button" class="pri" style="margin: 12px 0" @click="make">এখনই ব্যাকআপ নিন</button>
        <Grid :columns="[{ key: 'name', label: 'ফাইল' }, { key: 'size_kb', label: 'KB', type: 'num' }]" :rows="rows" :actions="() => [{ label: 'ডাউনলোড', run: (r) => download(`backups/${r.name}`, r.name) }]" empty="এখনো কোনো ব্যাকআপ নেই" />
    </section>
    <section class="card">
        <h2>খাতা থেকে তথ্য তোলা (CSV)</h2>
        <p class="muted">টেমপ্লেট নামিয়ে Excel-এ পূরণ করুন, “CSV UTF-8” হিসেবে সেভ করে আপলোড করুন। শুরুর স্টক “স্টক → বর্তমান স্টক” পাতা থেকে যোগ করুন।</p>
        <div v-for="t in [['customers', 'কাস্টমার ও তাদের বকেয়া'], ['suppliers', 'সাপ্লায়ার ও তাদের পাওনা']]" :key="t[0]" class="line" style="flex-wrap: wrap">
            <b>{{ t[1] }}</b>
            <span class="tools">
                <button type="button" class="sm" @click="download(`import/${t[0]}`, `${t[0]}.csv`)">টেমপ্লেট</button>
                <input type="file" accept=".csv,text/csv" style="max-width: 260px" :aria-label="`${t[1]} আপলোড`" @change="upload(t[0], $event)" />
            </span>
        </div>
    </section>
</template>
