<script setup>
import { onBeforeUnmount, onMounted } from 'vue';

defineProps({ title: String, big: Boolean });
const emit = defineEmits(['close']);
const onKey = (e) => e.key === 'Escape' && emit('close');
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="veil">
        <div class="dialog" :class="{ big }" role="dialog" aria-modal="true" :aria-label="title">
            <header>
                <h2>{{ title }}</h2>
                <button type="button" class="sm noprint" aria-label="বন্ধ করুন" @click="emit('close')">✕</button>
            </header>
            <slot />
        </div>
    </div>
</template>
