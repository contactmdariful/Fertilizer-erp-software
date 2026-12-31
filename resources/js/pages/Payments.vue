<script setup>
import { ref } from 'vue';
import { post } from '../api';
import Paged from '../components/Paged.vue';
import PartyPicker from '../components/PartyPicker.vue';
import { payParty } from '../party';
import { can, openForm } from '../store';

const props = defineProps({ type: String });
const list = ref(null);
const picked = ref(null);
const customer = props.type === 'customer';
const columns = [
    { key: 'id', label: 'রসিদ' }, { key: 'date', label: 'তারিখ', type: 'date' }, { key: 'party', label: customer ? 'কাস্টমার' : 'সাপ্লায়ার' },
    { key: 'account', label: 'মাধ্যম' }, { key: 'staff', label: 'স্টাফ' }, { key: 'amount', label: 'টাকা', type: 'money' }, { key: 'note', label: 'নোট' },
];

async function choose(party) {
    if (!party) return;
    picked.value = null;
    if (await payParty({ ...party, type: props.type })) list.value.reload();
}
const cancel = async (row) => {
    const done = await openForm({
        title: `রসিদ ${row.id} বাতিল`, fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }], ok: 'বাতিল করুন', danger: true,
        submit: (m) => post(`payments/${row.id}/void`, m),
    });
    if (done) list.value.reload();
};
const actions = (row) => (row.status === 'active' && can('void') ? [{ label: 'বাতিল', run: cancel, danger: true }] : []);
</script>

<template>
    <section class="card" style="display: flex; flex-direction: column; gap: 8px">
        <h2>{{ customer ? 'টাকা আদায় করুন' : 'সাপ্লায়ারকে টাকা দিন' }}</h2>
        <PartyPicker :model-value="picked" :type="type" @update:model-value="choose" />
    </section>
    <section class="card">
        <Paged ref="list" url="payments" :params="{ type }" :columns="columns" :actions="actions" :row-class="(r) => (r.status === 'void' ? 'off' : '')" empty="এখনো কিছু নেই" />
    </section>
</template>
