<script setup>
import { ref } from 'vue';
import { post } from '../api';
import Paged from '../components/Paged.vue';
import { toast } from '../store';

const list = ref(null);
const statuses = { queued: ['অপেক্ষায়', 'a'], sending: ['পাঠানো হচ্ছে', 'a'], sent: ['গেছে', 'g'], failed: ['ব্যর্থ', 'r'] };
async function resend(row) {
    await post(`sms/${row.id}/resend`);
    toast('আবার পাঠানো হচ্ছে');
    list.value.reload();
}
</script>

<template>
    <section class="card">
        <Paged ref="list" url="sms/log" :columns="[{ key: 'created_at', label: 'সময়' }, { key: 'mobile', label: 'মোবাইল' }, { key: 'message', label: 'বার্তা' }, { key: 'status', label: 'অবস্থা' }, { key: 'response', label: 'উত্তর' }]" :actions="(r) => (r.status === 'failed' ? [{ label: 'আবার পাঠান', run: resend }] : [])" empty="কোনো SMS পাঠানো হয়নি">
            <template #created_at="{ row }">{{ new Date(row.created_at).toLocaleString('en-GB') }}</template>
            <template #status="{ row }"><span class="tag" :class="statuses[row.status][1]">{{ statuses[row.status][0] }}</span></template>
        </Paged>
    </section>
</template>
