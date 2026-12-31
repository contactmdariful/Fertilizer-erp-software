<script setup>
import { onMounted, reactive, ref } from 'vue';
import { del, fetchBlob, formData, get, post } from '../api';
import { confirmAction, openForm, state, toast } from '../store';

const profile = reactive({ name: state.user.name, email: state.user.email || '', photo: null });
const password = reactive({ current: '', password: '', password_confirmation: '' });
const devices = ref([]);
const photo = ref('');

const loadPhoto = async () => state.user.photo && (photo.value = URL.createObjectURL(await fetchBlob('file', { path: state.user.photo })));
const loadDevices = async () => (devices.value = await get('profile/devices'));
onMounted(() => {
    if (state.user.must_change_password) return;
    loadPhoto();
    loadDevices();
});

async function saveProfile() {
    state.user = (await post('profile', formData(profile))).user;
    toast('সেভ হয়েছে');
    loadPhoto();
}
async function savePassword() {
    const res = await post('profile/password', password);
    state.user = res.user;
    Object.assign(password, { current: '', password: '', password_confirmation: '' });
    toast('পাসওয়ার্ড বদলেছে');
    loadDevices();
}
function changeMobile() {
    openForm({
        title: 'মোবাইল নম্বর বদলান',
        note: 'এই নম্বর দিয়েই লগইন করবেন।',
        fields: [{ key: 'mobile', label: 'নতুন নম্বর', type: 'tel', required: true }, { key: 'password', label: 'বর্তমান পাসওয়ার্ড', type: 'password', required: true, autocomplete: 'current-password' }],
        submit: async (m) => (state.user = (await post('profile/mobile', m)).user),
    });
}
async function remove(row) {
    if (await confirmAction('ডিভাইসটি লগআউট করবেন?', row.name)) {
        await del(`profile/devices/${row.id}`);
        loadDevices();
    }
}
</script>

<template>
    <div v-if="state.user.must_change_password" class="card amber">নিরাপত্তার জন্য আগে নিজের নতুন পাসওয়ার্ড দিন।</div>
    <div class="row">
        <form v-if="!state.user.must_change_password" class="card" style="display: flex; flex-direction: column; gap: 12px" @submit.prevent="saveProfile">
            <h2>আমার তথ্য</h2>
            <img v-if="photo" :src="photo" alt="প্রোফাইল ছবি" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover" />
            <label class="field">নাম<input v-model="profile.name" required /></label>
            <label class="field">ইমেইল<input v-model="profile.email" type="email" /></label>
            <label class="field">ছবি<input type="file" accept="image/*" @change="profile.photo = $event.target.files[0]" /></label>
            <div class="line"><span>মোবাইল: <b>{{ state.user.mobile }}</b></span><button type="button" class="sm" @click="changeMobile">বদলান</button></div>
            <button type="submit" class="pri">সেভ করুন</button>
        </form>
        <form class="card" style="display: flex; flex-direction: column; gap: 12px" @submit.prevent="savePassword">
            <h2>পাসওয়ার্ড বদলান</h2>
            <label class="field">{{ state.user.must_change_password ? 'অস্থায়ী পাসওয়ার্ড' : 'বর্তমান পাসওয়ার্ড' }}<input v-model="password.current" type="password" autocomplete="current-password" required /></label>
            <label class="field">নতুন পাসওয়ার্ড (8 অক্ষর বা বেশি)<input v-model="password.password" type="password" autocomplete="new-password" minlength="8" required /></label>
            <label class="field">আবার লিখুন<input v-model="password.password_confirmation" type="password" autocomplete="new-password" required /></label>
            <button type="submit" class="pri">পাসওয়ার্ড বদলান</button>
        </form>
    </div>
    <section v-if="!state.user.must_change_password" class="card">
        <h2>লগইন থাকা ডিভাইস</h2>
        <div v-for="d in devices" :key="d.id" class="line">
            <span>{{ d.name }} <span class="muted small">{{ d.last_used_at }}</span></span>
            <span v-if="d.current" class="tag g">এই ডিভাইস</span>
            <button v-else type="button" class="sm danger" @click="remove(d)">লগআউট</button>
        </div>
    </section>
</template>
