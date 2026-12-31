<script setup>
const props = defineProps({ fields: Array, model: Object, errors: { type: Object, default: () => ({}) } });

const visible = (f) => !f.show || f.show(props.model);
function toggle(key, value, on) {
    const list = new Set(props.model[key] || []);
    on ? list.add(value) : list.delete(value);
    props.model[key] = [...list];
}
</script>

<template>
    <div class="form">
        <template v-for="f in fields" :key="f.key">
            <template v-if="visible(f)">
                <label v-if="f.type === 'checkbox'" class="field check" :class="{ wide: f.wide }">
                    <input v-model="model[f.key]" type="checkbox" /> {{ f.label }}
                </label>
                <div v-else-if="f.type === 'checks'" class="field wide">
                    {{ f.label }}
                    <div class="form">
                        <label v-for="o in f.options" :key="o.value" class="field check">
                            <input type="checkbox" :checked="model[f.key]?.includes(o.value)" @change="toggle(f.key, o.value, $event.target.checked)" /> {{ o.label }}
                        </label>
                    </div>
                    <span v-if="f.hint" class="small muted">{{ f.hint }}</span>
                </div>
                <label v-else class="field" :class="{ wide: f.wide || f.type === 'textarea' }">
                    <span>{{ f.label }}<span v-if="f.required" class="red"> *</span></span>
                    <select v-if="f.type === 'select'" v-model="model[f.key]" :required="f.required">
                        <option v-for="o in typeof f.options === 'function' ? f.options(model) : f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <textarea v-else-if="f.type === 'textarea'" v-model="model[f.key]" rows="3" :required="f.required"></textarea>
                    <input v-else-if="f.type === 'file'" type="file" :accept="f.accept || 'image/*'" @change="model[f.key] = $event.target.files[0]" />
                    <input
                        v-else
                        v-model="model[f.key]"
                        :type="f.type === 'money' ? 'number' : f.type || 'text'"
                        :step="f.type === 'money' || f.type === 'number' ? 'any' : null"
                        :inputmode="f.type === 'money' || f.type === 'number' ? 'decimal' : f.type === 'tel' ? 'numeric' : null"
                        :min="f.min"
                        :max="f.max"
                        :required="f.required"
                        :list="f.suggest ? `list-${f.key}` : null"
                        :autocomplete="f.autocomplete || 'off'"
                    />
                    <datalist v-if="f.suggest" :id="`list-${f.key}`"><option v-for="s in f.suggest" :key="s" :value="s" /></datalist>
                    <span v-if="errors[f.key]" class="err">{{ errors[f.key][0] }}</span>
                    <span v-else-if="f.hint" class="small muted">{{ typeof f.hint === 'function' ? f.hint(model) : f.hint }}</span>
                </label>
            </template>
        </template>
    </div>
</template>
