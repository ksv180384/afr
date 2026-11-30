<script setup>
import { computed, ref } from 'vue';
import AfrCheckbox from '@/App/Components/Form/AfrCheckbox.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';

const props = defineProps({
  tags: { type: Array, required: true },
  modelValue: { type: Array, required: true },
  filter: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);
const search = ref('');
const matches = computed(() => {
  const query = search.value.trim().toLocaleLowerCase();
  return props.tags.filter(tag => tag.title.toLocaleLowerCase().includes(query));
});

function toggle(id, checked) {
  emit('update:modelValue', checked ? [...props.modelValue, id] : props.modelValue.filter(value => value !== id));
}
</script>

<template>
  <fieldset class="tag-field">
    <legend :class="filter ? 'field-title' : 'sr-only'">Теги</legend>
    <p v-if="filter" class="field-note">Посты хотя бы с одним из выбранных тегов.</p>
    <afr-input v-if="tags.length > 8" v-model="search" aria-label="Поиск тегов" placeholder="Найти тег" class="tag-search" />
    <div class="tag-options" role="group" aria-label="Доступные теги">
      <afr-checkbox v-for="tag in matches" :key="tag.id" class="tag-option" :class="{ checked: modelValue.includes(tag.id) }"
        :model-value="modelValue.includes(tag.id)" :label="tag.title" @update:model-value="toggle(tag.id, $event)" />
      <p v-if="!matches.length" class="p-2 text-sm text-slate-500">{{ tags.length ? 'По этому запросу тегов нет.' : 'Доступных тегов пока нет.' }}</p>
    </div>
  </fieldset>
</template>

<style scoped>
.tag-field { @apply min-w-0; }
.field-title { @apply text-base font-bold text-sky-950; }
.field-note { @apply mb-3 mt-1 text-sm text-slate-600; }
.tag-search { @apply mb-2; }
.tag-search :deep(input) { @apply min-h-10; }
.tag-options { @apply grid content-start gap-1 overflow-y-auto overscroll-contain p-0.5 sm:grid-cols-2; max-height: min(40dvh, 18rem); }
.tag-option { @apply min-h-11 min-w-0 rounded-lg border border-transparent px-2 py-1 hover:bg-sky-50; }
.tag-option.checked { @apply border-sky-200 bg-sky-50 text-sky-950; }
.tag-option :deep(label) { @apply min-w-0; overflow-wrap: anywhere; }
</style>
