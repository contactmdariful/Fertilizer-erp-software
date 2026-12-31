<script setup>
import { date, money, qty } from '../util';

defineProps({
    columns: Array, // {key, label, type}
    rows: Array,
    actions: Function, // row => [{label, run, danger}]
    total: Array,
    rowClass: Function,
    empty: { type: String, default: 'কোনো তথ্য নেই' },
});

const show = (value, type) => (value === null || value === undefined ? '' : type === 'money' ? money(value) : type === 'qty' || type === 'num' ? qty(value) : type === 'date' ? date(value) : value);
const numeric = (type) => ['money', 'qty', 'num'].includes(type);
</script>

<template>
    <div v-if="rows && !rows.length" class="empty">{{ empty }}</div>
    <div v-else class="scroll">
        <table class="stack">
            <thead>
                <tr>
                    <th v-for="c in columns" :key="c.key" :class="{ n: numeric(c.type) }">{{ c.label }}</th>
                    <th v-if="actions"></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, i) in rows" :key="row.id ?? i" :class="rowClass?.(row)">
                    <td v-for="c in columns" :key="c.key" :class="[{ n: numeric(c.type) }, c.class]" :data-label="c.label"><slot :name="c.key" :row="row">{{ show(row[c.key], c.type) }}</slot></td>
                    <td v-if="actions" class="n" data-label="">
                        <span class="tools end">
                            <button v-for="a in actions(row)" :key="a.label" type="button" class="sm" :class="{ danger: a.danger, pri: a.primary }" @click="a.run(row)">{{ a.label }}</button>
                        </span>
                    </td>
                </tr>
                <tr v-if="total && rows?.length" class="sum">
                    <td v-for="(c, i) in columns" :key="c.key" :class="{ n: numeric(c.type) }" :data-label="c.label">{{ typeof total[i] === 'string' ? total[i] : show(total[i], c.type) }}</td>
                    <td v-if="actions"></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
