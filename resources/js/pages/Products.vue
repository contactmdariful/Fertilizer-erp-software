<script setup>
import { computed, onMounted, ref } from 'vue';
import { get, post } from '../api';
import { toast } from '../store';
import { money, qty, unit } from '../util';

const variants = ref([]);
const editing = ref(null);
const q = ref('');
const load = async () => (variants.value = await get('variants', { all: 1 }));
onMounted(load);

const products = computed(() => {
    const map = new Map();
    for (const v of variants.value) {
        if (!`${v.product} ${v.brand || ''}`.toLowerCase().includes(q.value.trim().toLowerCase())) continue;
        if (!map.has(v.product_id)) map.set(v.product_id, { id: v.product_id, name: v.product, brand: v.brand, sizes: [] });
        map.get(v.product_id).sizes.push(v);
    }
    return [...map.values()];
});

const blank = (kind = 'pack', weight = 50) => ({ label: kind === 'loose' ? 'খোলা' : `${weight} কেজি`, kind, weight_kg: weight, sale_price: '', wholesale_price: '', low_stock: '', active: true });
const create = () => (editing.value = { id: null, name: '', brand: '', active: true, variants: [blank('pack', 50), blank('loose', 1)] });
const edit = (p) =>
    (editing.value = { id: p.id, name: p.name, brand: p.brand, active: p.sizes.some((v) => v.product_active), variants: p.sizes.map((v) => ({ id: v.id, label: v.label, kind: v.kind, weight_kg: v.weight_kg, sale_price: v.sale_price, wholesale_price: v.wholesale_price, low_stock: v.low_stock, active: v.size_active })) });

async function save() {
    const e = editing.value;
    await post(e.id ? `products/${e.id}` : 'products', { ...e, variants: e.variants.map((v) => ({ ...v, wholesale_price: v.wholesale_price || 0, low_stock: v.low_stock || 0 })) });
    toast('সেভ হয়েছে');
    editing.value = null;
    load();
}
</script>

<template>
    <div class="tools">
        <input v-model="q" class="grow" type="search" placeholder="পণ্য খুঁজুন" aria-label="পণ্য খুঁজুন" />
        <button type="button" class="pri" @click="create">+ নতুন পণ্য</button>
    </div>
    <div v-if="!products.length" class="card empty">কোনো পণ্য নেই। “নতুন পণ্য” চেপে ইউরিয়া, টিএসপি ইত্যাদি যোগ করুন।</div>
    <section v-for="p in products" :key="p.id" class="card">
        <div class="tools" style="justify-content: space-between; margin-bottom: 8px">
            <h2>{{ p.name }} <span class="muted">{{ p.brand }}</span></h2>
            <button type="button" class="sm" @click="edit(p)">দাম ও সাইজ বদলান</button>
        </div>
        <Grid
            :columns="[{ key: 'label', label: 'সাইজ' }, { key: 'sale_price', label: 'খুচরা', type: 'money' }, { key: 'wholesale_price', label: 'পাইকারি', type: 'money' }, { key: 'avg_cost', label: 'গড় ক্রয়দর', type: 'money' }, { key: 'total_stock', label: 'স্টক', type: 'qty' }, { key: 'low_stock', label: 'কম স্টক সীমা', type: 'qty' }]"
            :rows="p.sizes"
            :row-class="(v) => (v.active ? '' : 'off')"
        />
    </section>

    <Modal v-if="editing" :title="editing.id ? 'পণ্য সম্পাদনা' : 'নতুন পণ্য'" big @close="editing = null">
        <form style="display: flex; flex-direction: column; gap: 12px" @submit.prevent="save">
            <div class="form">
                <label class="field">পণ্যের নাম *<input v-model="editing.name" required /></label>
                <label class="field">ব্র্যান্ড/কোম্পানি<input v-model="editing.brand" /></label>
                <label class="field check"><input v-model="editing.active" type="checkbox" /> পণ্য চালু</label>
            </div>
            <div v-for="(v, i) in editing.variants" :key="i" class="form" style="border-top: 1px solid #e3e8ef; padding-top: 12px; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); align-items: end">
                <label class="field">ধরন<select v-model="v.kind" :disabled="!!v.id"><option value="pack">বস্তা/প্যাকেট</option><option value="loose">খোলা (কেজি)</option></select></label>
                <label class="field">সাইজের নাম<input v-model="v.label" required /></label>
                <label v-if="v.kind === 'pack'" class="field">ওজন (কেজি)<input v-model="v.weight_kg" type="number" step="any" min="0.01" :disabled="!!v.id" required /></label>
                <label class="field">খুচরা দাম *<input v-model="v.sale_price" type="number" step="any" min="0" required /></label>
                <label class="field">পাইকারি দাম<input v-model="v.wholesale_price" type="number" step="any" min="0" /></label>
                <label class="field">কম স্টক সীমা ({{ unit(v.kind) }})<input v-model="v.low_stock" type="number" step="any" min="0" /></label>
                <label class="field check"><input v-model="v.active" type="checkbox" /> চালু</label>
                <button v-if="!v.id && editing.variants.length > 1" type="button" class="sm danger" @click="editing.variants.splice(i, 1)">বাদ</button>
            </div>
            <div class="tools">
                <button type="button" @click="editing.variants.push(blank('pack', 5))">+ আরেকটি সাইজ</button>
            </div>
            <div class="tools end">
                <button type="button" @click="editing = null">থাক</button>
                <button type="submit" class="pri">সেভ করুন</button>
            </div>
        </form>
    </Modal>
</template>
