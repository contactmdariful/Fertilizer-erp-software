<script setup>
import { useRouter } from 'vue-router';
import Paged from '../components/Paged.vue';

const router = useRouter();
const columns = [
    { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'sale_id', label: 'মেমো' }, { key: 'customer', label: 'কাস্টমার' }, { key: 'staff', label: 'স্টাফ' },
    { key: 'total', label: 'ফেরত মূল্য', type: 'money' }, { key: 'refund', label: 'নগদ ফেরত', type: 'money' },
];
</script>

<template>
    <p class="muted">ফেরত নিতে বিক্রির তালিকা থেকে মেমো খুলে “ফেরত নিন” চাপুন।</p>
    <section class="card">
        <Paged url="sale-returns" :columns="columns" :actions="() => [{ label: 'মেমো', run: (r) => router.push(`/memo/${r.sale_id}`) }]" empty="কোনো ফেরত নেই" />
    </section>
</template>
