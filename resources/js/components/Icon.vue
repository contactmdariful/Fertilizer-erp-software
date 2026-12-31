<script setup>
import { icons } from '../icons';
defineProps({ name: String, size: { type: [Number, String], default: 18 }, stroke: { type: [Number, String], default: 1.8 } });
</script>

<template>
    <svg class="ic" :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" :stroke-width="stroke" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="icons[name] || icons.list" /></svg>
</template>
