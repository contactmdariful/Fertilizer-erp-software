<script setup>
import { onMounted, reactive, ref } from 'vue';
import { get } from '../api';
import Paged from '../components/Paged.vue';

const staff = ref([]);
const filter = reactive({ user_id: '' });
onMounted(async () => (staff.value = await get('staff')));
const actions = {
    login: 'লগইন', sale_void: 'বিল বাতিল', sale_return: 'বিক্রি ফেরত', price_changed: 'দাম বদলে বিক্রি', price_change: 'কেনার সময় দাম বদল', price_list_changed: 'মূল্য তালিকা বদল',
    purchase_void: 'চালান বাতিল', purchase_return: 'কেনা ফেরত', stock_adjust: 'স্টক সমন্বয়', stock_opening: 'শুরুর স্টক', transfer_cancelled: 'স্থানান্তর বাতিল',
    payment_void: 'পেমেন্ট বাতিল', expense_void: 'খরচ বাতিল', money_move_void: 'টাকা স্থানান্তর বাতিল', day_closed: 'দিন বন্ধ', export: 'রিপোর্ট বের করা',
    staff_created: 'স্টাফ যোগ', staff_updated: 'স্টাফ বদল', staff_reset: 'পাসওয়ার্ড রিসেট', staff_disable: 'অ্যাকাউন্ট বন্ধ', staff_enable: 'অ্যাকাউন্ট চালু', staff_logout: 'জোর করে লগআউট',
    password_changed: 'পাসওয়ার্ড বদল', mobile_changed: 'নম্বর বদল', settings: 'সেটিংস বদল', backup: 'ব্যাকআপ', import: 'ইমপোর্ট',
};
</script>

<template>
    <div class="tools">
        <select v-model="filter.user_id" aria-label="স্টাফ"><option value="">সবাই</option><option v-for="s in staff" :key="s.id" :value="s.id">{{ s.name }}</option></select>
    </div>
    <section class="card">
        <Paged url="activity" :params="filter" :columns="[{ key: 'created_at', label: 'সময়' }, { key: 'user', label: 'কে' }, { key: 'action', label: 'কাজ' }, { key: 'subject', label: 'বিষয়' }, { key: 'detail', label: 'বিস্তারিত' }]">
            <template #created_at="{ row }">{{ new Date(row.created_at.replace(' ', 'T') + '+06:00').toLocaleString('en-GB') }}</template>
            <template #action="{ row }">{{ actions[row.action] || row.action }}</template>
        </Paged>
    </section>
</template>
