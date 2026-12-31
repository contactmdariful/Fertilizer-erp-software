<script setup>
import Paged from '../components/Paged.vue';

const columns = [
    { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'purchase_id', label: 'চালান' }, { key: 'supplier', label: 'সাপ্লায়ার' },
    { key: 'total', label: 'ফেরত মূল্য', type: 'money' }, { key: 'refund', label: 'টাকা ফেরত', type: 'money' },
];
</script>

<template>
    <p class="muted">ফেরত দিতে <router-link to="/purchases">কেনার তালিকা</router-link> থেকে চালান খুলুন।</p>
    <section class="card"><Paged url="purchase-returns" :columns="columns" empty="কোনো ফেরত নেই" /></section>
</template>
