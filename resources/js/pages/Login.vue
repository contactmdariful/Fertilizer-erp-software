<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { post } from '../api';
import { loadMe } from '../router';
import { setToken, toast } from '../store';

const router = useRouter();
const route = useRoute();
const form = reactive({ mobile: '', password: '', code: '', password_confirmation: '' });
const step = ref('login'); // login | forgot | reset
const busy = ref(false);

async function submit() {
    busy.value = true;
    try {
        if (step.value === 'login') {
            const ua = navigator.userAgent;
            const device = /Android/.test(ua) ? 'অ্যান্ড্রয়েড ফোন' : /iPhone|iPad/.test(ua) ? 'আইফোন' : 'কম্পিউটার';
            const res = await post('login', { mobile: form.mobile, password: form.password, device });
            setToken(res.token);
            await loadMe();
            const next = String(route.query.next || '/');
            router.replace(next.startsWith('/') && !next.startsWith('//') ? next : '/');
        } else if (step.value === 'forgot') {
            await post('forgot', { mobile: form.mobile });
            form.password = '';
            step.value = 'reset';
            toast('নম্বরটি নিবন্ধিত থাকলে কোড পাঠানো হয়েছে');
        } else {
            await post('reset', form);
            step.value = 'login';
            form.password = '';
            toast('পাসওয়ার্ড বদলেছে। এবার লগইন করুন।');
        }
    } catch (e) {
        if (!e.handled) throw e;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="login">
        <form @submit.prevent="submit">
            <h1>সার খাতা</h1>
            <label class="field">মোবাইল নম্বর<input v-model="form.mobile" type="tel" inputmode="numeric" autocomplete="username" required /></label>
            <label v-if="step === 'login'" class="field">পাসওয়ার্ড<input v-model="form.password" type="password" autocomplete="current-password" required /></label>
            <template v-if="step === 'reset'">
                <label class="field">SMS-এ পাওয়া কোড<input v-model="form.code" inputmode="numeric" required /></label>
                <label class="field">নতুন পাসওয়ার্ড (8 অক্ষর বা বেশি)<input v-model="form.password" type="password" autocomplete="new-password" minlength="8" required /></label>
                <label class="field">আবার লিখুন<input v-model="form.password_confirmation" type="password" autocomplete="new-password" required /></label>
            </template>
            <button class="pri" type="submit" :disabled="busy">{{ step === 'login' ? 'লগইন' : step === 'forgot' ? 'কোড পাঠান' : 'পাসওয়ার্ড বদলান' }}</button>
            <button type="button" class="link" @click="step = step === 'login' ? 'forgot' : 'login'">{{ step === 'login' ? 'পাসওয়ার্ড ভুলে গেছেন?' : 'লগইনে ফিরুন' }}</button>
        </form>
    </div>
</template>
