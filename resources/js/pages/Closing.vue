<script setup>
import { onMounted, ref } from 'vue';
import { get, post } from '../api';
import Paged from '../components/Paged.vue';
import { openForm } from '../store';
import { money } from '../util';

const accounts = ref([]);
const list = ref(null);
const load = async () => (accounts.value = (await get('accounts')).filter((a) => a.active));
onMounted(load);

async function close(a) {
    const done = await openForm({
        title: `${a.name}: আজকের হিসাব বন্ধ`,
        note: `হিসাব অনুযায়ী থাকার কথা ${money(a.balance)}`,
        fields: [{ key: 'counted', label: 'গুনে যা পেলেন (৳)', type: 'money', required: true, min: 0 }, { key: 'note', label: 'পার্থক্য থাকলে কারণ' }],
        model: { account_id: a.id },
        ok: 'দিন বন্ধ করুন',
        submit: (m) => post('closings', m),
    });
    if (done) {
        load();
        list.value.reload();
    }
}
</script>

<template>
    <p class="muted">দিন শেষে টাকা গুনে মিলিয়ে নিন। বন্ধ করা আগের দিনের তারিখে স্টাফ আর কিছু লিখতে পারবে না।</p>
    <div class="stats">
        <div v-for="a in accounts" :key="a.id" class="card stat">
            <span>{{ a.name }}</span><b>{{ money(a.balance) }}</b>
            <button type="button" class="pri sm" @click="close(a)">মিলিয়ে বন্ধ করুন</button>
        </div>
    </div>
    <section class="card">
        <Paged ref="list" url="closings" :columns="[{ key: 'date', label: 'তারিখ', type: 'date' }, { key: 'account', label: 'অ্যাকাউন্ট' }, { key: 'staff', label: 'স্টাফ' }, { key: 'system', label: 'হিসাবে', type: 'money' }, { key: 'counted', label: 'গণনায়', type: 'money' }, { key: 'difference', label: 'পার্থক্য', type: 'money' }, { key: 'note', label: 'কারণ' }]" empty="এখনো কোনো দিন বন্ধ করা হয়নি" />
    </section>
</template>
