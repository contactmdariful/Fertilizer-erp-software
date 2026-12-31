<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { del, get } from '../api';
import { confirmAction, state } from '../store';

const router = useRouter();
const rows = ref(null);
const load = async () => (rows.value = await get('held'));
onMounted(load);

async function resume(row) {
    const key = `cart-${state.user.id}`;
    const now = JSON.parse(localStorage.getItem(key) || 'null');
    if (now?.items?.length && !(await confirmAction('চলতি বিল বদলাবেন?', 'POS-এ একটি অসম্পূর্ণ বিল আছে। এই হোল্ড বিল আনলে সেটি মুছে যাবে।', 'আনুন'))) return;
    state.warehouse = row.warehouse_id;
    localStorage.setItem(key, JSON.stringify({ ...row.data, held_id: row.id }));
    router.push('/pos');
}
const remove = async (row) => {
    if (await confirmAction('হোল্ড বিল মুছবেন?', row.label)) {
        await del(`held/${row.id}`);
        load();
    }
};
</script>

<template>
    <section class="card">
        <Grid
            :columns="[{ key: 'label', label: 'নাম' }, { key: 'at', label: 'সময়' }]"
            :rows="rows || []"
            :actions="() => [{ label: 'আবার খুলুন', run: resume, primary: true }, { label: 'মুছুন', run: remove, danger: true }]"
            empty="কোনো হোল্ড করা বিল নেই"
        />
    </section>
</template>
