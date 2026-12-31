<script setup>
import { ref, watch } from 'vue';
import { state, toast } from '../store';

const errors = ref({});
const saving = ref(false);
watch(() => state.dialog, () => { errors.value = {}; saving.value = false; });

function close(result = null) {
    state.dialog?.resolve(result);
    state.dialog = null;
}

async function save() {
    const d = state.dialog;
    saving.value = true;
    errors.value = {};
    try {
        const result = await d.submit(d.model);
        if (state.dialog === d) close(result ?? true);
        if (!d.danger && d.fields.length) toast('সেভ হয়েছে');
    } catch (e) {
        errors.value = e.errors || {};
        if (!e.handled) throw e;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Modal v-if="state.dialog" :title="state.dialog.title" @close="close()">
        <form @submit.prevent="save">
            <p v-if="state.dialog.note" class="muted" style="margin-bottom: 12px; white-space: pre-line">{{ state.dialog.note }}</p>
            <Fields :fields="state.dialog.fields" :model="state.dialog.model" :errors="errors" />
            <div class="tools end" style="margin-top: 16px">
                <button type="button" @click="close()">থাক</button>
                <button type="submit" :class="state.dialog.danger ? 'danger' : 'pri'" :disabled="saving">{{ saving ? 'অপেক্ষা করুন…' : state.dialog.ok }}</button>
            </div>
        </form>
    </Modal>
</template>
