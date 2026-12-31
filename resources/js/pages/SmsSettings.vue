<script setup>
import { onMounted, ref } from 'vue';
import { get, post } from '../api';
import { state, toast } from '../store';

const props = defineProps({ section: String });
const data = ref(null);
const apiKey = ref('');
const testNumber = ref('');
const balance = ref('');
const load = async () => (data.value = await get('settings/sms'));
onMounted(load);

async function save() {
    await post('settings/sms', { enabled: data.value.enabled, sender_id: data.value.sender_id, api_key: apiKey.value, events: data.value.events });
    apiKey.value = '';
    state.app.sms_enabled = data.value.enabled;
    toast('সেভ হয়েছে');
    load();
}
async function test() {
    const res = await post('sms/test', { mobile: testNumber.value });
    toast(res.ok ? 'পরীক্ষামূলক SMS গেছে' : `যায়নি: ${res.note}`, !res.ok);
}
const check = async () => (balance.value = (await get('sms/balance')).balance);
</script>

<template>
    <div v-if="!data" class="empty">লোড হচ্ছে…</div>
    <form v-else style="display: flex; flex-direction: column; gap: 16px" @submit.prevent="save">
        <section v-if="section === 'api'" class="card">
            <h2>Bulk SMS BD সংযোগ</h2>
            <label class="field check"><input v-model="data.enabled" type="checkbox" /> SMS চালু করুন</label>
            <div class="form" style="margin-top: 8px">
                <label class="field">API Key<input v-model="apiKey" type="password" autocomplete="new-password" :placeholder="data.api_key_hint || 'API key পেস্ট করুন'" />
                    <span class="small muted">{{ data.api_key_hint ? `সেভ করা আছে ${data.api_key_hint}। বদলাতে চাইলে নতুনটি দিন।` : 'bulksmsbd.net অ্যাকাউন্টে পাবেন' }}</span>
                </label>
                <label class="field">Sender ID<input v-model="data.sender_id" maxlength="30" /></label>
            </div>
        </section>
        <section v-if="section === 'rules'" class="card">
            <h2>কোন কাজে SMS যাবে</h2>
            <p class="muted small">লেখায় ব্যবহার করা যায়: {customer} {amount} {due} {memo} {shop} {date} {password} {collected} {items}</p>
            <div v-for="(e, key) in data.events" :key="key" class="item" style="margin-top: 12px">
                <label class="field check"><input v-model="e.on" type="checkbox" /> <b>{{ e.label }}</b> <span class="muted">→ {{ e.to }}</span></label>
                <textarea v-model="e.template" rows="2" maxlength="480" :aria-label="`${e.label}-এর বার্তা`"></textarea>
                <span class="small muted">{{ e.template.length }} অক্ষর · আনুমানিক {{ Math.max(1, Math.ceil(e.template.length / (e.template.length > 70 ? 67 : 70))) }}টি SMS</span>
            </div>
        </section>
        <button type="submit" class="pri">সেভ করুন</button>
    </form>
    <section v-if="data && section === 'api' && state.app.sms_enabled" class="card">
        <h2>পরীক্ষা</h2>
        <div class="tools">
            <input v-model="testNumber" type="tel" inputmode="numeric" placeholder="01XXXXXXXXX" aria-label="পরীক্ষার নম্বর" />
            <button type="button" @click="test">পরীক্ষামূলক SMS</button>
            <button type="button" @click="check">ব্যালান্স দেখুন</button>
            <b v-if="balance">ব্যালান্স: {{ balance }}</b>
        </div>
    </section>
</template>
