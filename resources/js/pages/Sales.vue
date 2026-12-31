<script setup>
import { reactive } from 'vue';
import { useRouter } from 'vue-router';
import Paged from '../components/Paged.vue';

const router = useRouter();
const filter = reactive({ q: '', from: '', to: '' });
const columns = [
    { key: 'id', label: 'মেমো' }, { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'customer', label: 'কাস্টমার' }, { key: 'staff', label: 'বিক্রেতা' },
    { key: 'total', label: 'মোট', type: 'money' }, { key: 'due', label: 'বাকি', type: 'money', class: 'red' }, { key: 'status', label: 'অবস্থা' },
];
</script>

<template>
    <section class="card">
        <div class="tools" style="margin-bottom: 12px">
            <input v-model="filter.q" class="grow" type="search" placeholder="মেমো নম্বর, নাম বা মোবাইল" aria-label="খুঁজুন" />
            <input v-model="filter.from" type="date" aria-label="শুরুর তারিখ" />
            <input v-model="filter.to" type="date" aria-label="শেষ তারিখ" />
        </div>
        <Paged url="sales" :params="filter" :columns="columns" :row-class="(r) => (r.status === 'void' ? 'off' : '')" :actions="() => [{ label: 'দেখুন', run: (r) => router.push(`/memo/${r.id}`) }]">
            <template #status="{ row }">
                <span v-if="row.status === 'void'" class="tag">বাতিল</span><span v-else-if="row.due > 0" class="tag r">বাকি আছে</span><span v-else class="tag g">পরিশোধ</span>
            </template>
        </Paged>
    </section>
</template>
