<script setup>
import { ref, watch } from 'vue';
import { get, post } from '../api';
import { can, openForm } from '../store';
import { money } from '../util';

const props = defineProps({ modelValue: Object, type: { type: String, default: 'customer' }, placeholder: String });
const emit = defineEmits(['update:modelValue']);
const q = ref('');
const found = ref([]);
const open = ref(false);
const input = ref(null);

let timer;
let sequence = 0;
async function search() {
    const mine = ++sequence;
    const res = await get('parties', { type: props.type, q: q.value, per_page: 8 });
    if (mine === sequence) found.value = res.data;
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(search, 250); });

function pick(p) {
    emit('update:modelValue', p);
    open.value = false;
    q.value = '';
}

async function add() {
    const typed = q.value.trim();
    open.value = false;
    const mobile = /^0?1\d+$/.test(typed);
    const made = await openForm({
        title: props.type === 'customer' ? 'নতুন কাস্টমার' : 'নতুন সাপ্লায়ার',
        fields: [
            { key: 'name', label: 'নাম', required: true },
            { key: 'mobile', label: 'মোবাইল', type: 'tel' },
            { key: 'address', label: 'ঠিকানা', wide: true },
        ],
        model: { name: mobile ? '' : typed, mobile: mobile ? typed : '' },
        submit: (m) => post('parties', { ...m, type: props.type }),
    });
    if (made?.id) pick(made);
}

defineExpose({ add, focus: () => { emit('update:modelValue', null); setTimeout(() => input.value?.focus()); } });
</script>

<template>
    <div style="position: relative">
        <div v-if="modelValue" class="line" style="border: 1px solid #0b7c79; border-radius: 8px; padding: 6px 12px">
            <span>
                <b>{{ modelValue.name }}</b> <span class="muted">{{ modelValue.mobile }}</span>
                <span v-if="modelValue.balance" class="small" :class="modelValue.balance > 0 ? 'red' : 'green'" style="display: block">
                    {{ modelValue.balance > 0 ? (type === 'customer' ? 'আগের বকেয়া ' : 'আগের দেনা ') : 'অগ্রিম ' }}{{ money(Math.abs(modelValue.balance)) }}
                    <template v-if="modelValue.credit_limit"> · বাকির সীমা {{ money(modelValue.credit_limit) }}</template>
                </span>
            </span>
            <button type="button" class="sm" @click="emit('update:modelValue', null)">বদলান</button>
        </div>
        <template v-else>
            <input ref="input" v-model="q" :placeholder="placeholder || 'নাম বা মোবাইল দিয়ে খুঁজুন'" autocomplete="off" @focus="open = true; search()" @blur="open = false" />
            <div v-if="open" class="card" style="position: absolute; left: 0; right: 0; z-index: 25; padding: 4px; max-height: 280px; overflow-y: auto; box-shadow: 0 8px 24px rgba(16, 42, 67, 0.15)" @mousedown.prevent>
                <button v-for="p in found" :key="p.id" type="button" style="width: 100%; justify-content: space-between; border: 0" @click="pick(p)">
                    <span>{{ p.name }} <span class="muted">{{ p.mobile }}</span></span>
                    <span v-if="p.balance > 0" class="red">{{ money(p.balance) }}</span>
                </button>
                <div v-if="!found.length" class="muted" style="padding: 8px 12px">পাওয়া যায়নি</div>
                <button v-if="type === 'customer' ? can('sell') : can('purchase')" type="button" class="link" style="width: 100%" @click="add">+ নতুন যোগ করুন</button>
            </div>
        </template>
    </div>
</template>
