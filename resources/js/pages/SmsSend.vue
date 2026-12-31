<script setup>
import { ref, watch } from 'vue';
import { post } from '../api';
import PartyPicker from '../components/PartyPicker.vue';
import { toast } from '../store';

const party = ref(null);
const mobile = ref('');
const message = ref('');
watch(party, (p) => p && (mobile.value = p.mobile || ''));

async function send() {
    await post('sms/send', { mobile: mobile.value, message: message.value });
    toast('SMS পাঠানো হচ্ছে');
    message.value = '';
}
</script>

<template>
    <form class="card" style="display: flex; flex-direction: column; gap: 12px; max-width: 560px" @submit.prevent="send">
        <div class="field">কাস্টমার (ঐচ্ছিক)<PartyPicker v-model="party" /></div>
        <label class="field">মোবাইল নম্বর<input v-model="mobile" type="tel" inputmode="numeric" pattern="01[0-9]{9}" required /></label>
        <label class="field">বার্তা<textarea v-model="message" rows="4" maxlength="480" required></textarea></label>
        <span class="small muted">{{ message.length }} অক্ষর</span>
        <button type="submit" class="pri">পাঠান</button>
    </form>
    <p class="muted">বকেয়ার তাগাদা একসাথে পাঠাতে <router-link to="/dues">কাস্টমারের বকেয়া</router-link> পাতায় যান।</p>
</template>
