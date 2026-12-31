<script setup>
import { reactive } from 'vue';
import { post } from '../api';
import { state, toast } from '../store';

const model = reactive({ sales_target: state.app.sales_target || '', default_credit_limit: state.app.default_credit_limit || '' });
async function save() {
    const values = { sales_target: Number(model.sales_target) || 0, default_credit_limit: Number(model.default_credit_limit) || 0 };
    await post('settings/alerts', values);
    Object.assign(state.app, values);
    toast('সেভ হয়েছে');
}
</script>

<template>
    <form class="card step" style="max-width: 640px" @submit.prevent="save">
        <label class="field">মাসের বিক্রি লক্ষ্য (৳)<input v-model="model.sales_target" type="number" inputmode="numeric" min="0" step="any" />
            <small>ড্যাশবোর্ডে কত শতাংশ পূরণ হলো দেখাবে। না চাইলে খালি রাখুন।</small>
        </label>
        <label class="field">নতুন কাস্টমারের বাকির সীমা (৳)<input v-model="model.default_credit_limit" type="number" inputmode="numeric" min="0" step="any" />
            <small>নতুন কাস্টমার যোগ করলে এই সীমা বসবে। কারও জন্য আলাদা হলে কাস্টমার "সম্পাদনা" থেকে বদলান। খালি মানে সীমা নেই।</small>
        </label>
        <div class="line"><span>কম স্টকের সতর্কতা প্রতিটি পণ্যে আলাদা করে দেওয়া হয়</span><router-link class="btn" to="/products"><Icon name="tag" />পণ্য ও দাম</router-link></div>
        <button type="submit" class="pri" style="align-self: flex-start">সেভ করুন</button>
    </form>
</template>
