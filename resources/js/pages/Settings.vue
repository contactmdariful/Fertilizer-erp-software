<script setup>
import { reactive } from 'vue';
import { post } from '../api';
import { state, toast } from '../store';

const props = defineProps({ section: String });
const a = state.app;
const model = reactive({ shop_name: a.shop_name, shop_address: a.shop_address, shop_mobile: a.shop_mobile, memo_footer: a.memo_footer, memo_size: a.memo_size });
const all = [
    { key: 'shop_name', label: 'দোকানের নাম', required: true },
    { key: 'shop_mobile', label: 'দোকানের মোবাইল' },
    { key: 'shop_address', label: 'ঠিকানা', wide: true },
    { key: 'memo_size', label: 'মেমোর কাগজ', type: 'select', options: [{ value: '58', label: '58mm থার্মাল' }, { value: '80', label: '80mm থার্মাল' }, { value: 'A4', label: 'A4' }] },
    { key: 'memo_footer', label: 'মেমোর নিচের লেখা', wide: true },
];
const memo = ['memo_size', 'memo_footer'];
const fields = all.filter((f) => memo.includes(f.key) === (props.section === 'memo'));
async function save() {
    await post('settings/shop', model);
    Object.assign(state.app, model);
    toast('সেভ হয়েছে');
}
</script>

<template>
    <form class="card" style="display: flex; flex-direction: column; gap: 16px; max-width: 720px" @submit.prevent="save">
        <Fields :fields="fields" :model="model" />
        <button type="submit" class="pri" style="align-self: flex-start">সেভ করুন</button>
    </form>
</template>
