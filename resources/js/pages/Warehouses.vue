<script setup>
import { onMounted, ref } from 'vue';
import { get, post } from '../api';
import { openForm } from '../store';

const rows = ref([]);
const load = async () => (rows.value = await get('warehouses'));
onMounted(load);

async function edit(row) {
    const done = await openForm({
        title: row ? 'গুদাম সম্পাদনা' : 'নতুন গুদাম',
        fields: [{ key: 'name', label: 'নাম', required: true }, { key: 'address', label: 'ঠিকানা' }, { key: 'active', label: 'চালু', type: 'checkbox' }],
        model: row ? { name: row.name, address: row.address, active: !!row.active } : { active: true },
        submit: (m) => post(row ? `warehouses/${row.id}` : 'warehouses', m),
    });
    if (done) load();
}
</script>

<template>
    <div class="tools"><button type="button" class="pri" @click="edit()">+ নতুন গুদাম</button></div>
    <section class="card">
        <Grid :columns="[{ key: 'name', label: 'নাম' }, { key: 'address', label: 'ঠিকানা' }, { key: 'active', label: 'অবস্থা' }]" :rows="rows" :actions="() => [{ label: 'সম্পাদনা', run: edit }]">
            <template #active="{ row }"><span class="tag" :class="row.active ? 'g' : ''">{{ row.active ? 'চালু' : 'বন্ধ' }}</span></template>
        </Grid>
    </section>
</template>
