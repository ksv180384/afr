<script setup>
import { computed, ref } from 'vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import PostTagOptions from './PostTagOptions.vue';
import PostTags from './PostTags.vue';

const props = defineProps({
  modelValue: { type: Array, required: true },
  tags: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);
const open = ref(false);
const draft = ref([]);
const selected = computed(() => props.tags.filter(tag => props.modelValue.includes(tag.id)));

function showPicker() {
  draft.value = selected.value.map(tag => tag.id);
  open.value = true;
}
function apply() {
  open.value = false;
  emit('update:modelValue', draft.value);
}
</script>

<template>
  <div class="tag-picker">
    <post-tags :tags="selected" />
    <afr-button v-if="!disabled && tags.length" class="picker-trigger" aria-haspopup="dialog"
      :aria-expanded="open" @click="showPicker">{{ selected.length ? 'Изменить теги' : 'Выбрать теги' }}</afr-button>
    <span v-if="!tags.length" class="text-sm text-slate-500">Доступных тегов пока нет.</span>
    <span v-else-if="disabled && !selected.length" class="text-sm text-slate-500">Теги не выбраны.</span>

    <afr-dialog v-model="open" scroll-body width="28rem">
      <template #header>Теги поста</template>
      <post-tag-options v-model="draft" :tags="tags" />
      <template #footer>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <afr-button text :disabled="!draft.length" @click="draft = []">Снять выбор</afr-button>
          <afr-button type="primary" class="min-h-11 px-4" @click="apply">Готово</afr-button>
        </div>
      </template>
    </afr-dialog>
  </div>
</template>

<style scoped>
.tag-picker { @apply grid min-w-0 justify-items-start gap-2; }
.tag-picker .picker-trigger { @apply min-h-11 rounded-lg border-slate-300 bg-white px-3 text-sm font-semibold text-sky-800 hover:bg-slate-50; }
</style>
