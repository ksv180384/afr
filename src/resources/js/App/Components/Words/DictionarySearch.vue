<script setup>
import { ref } from 'vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrCloseBtn from '@/App/Components/Form/AfrCloseBtn.vue';
import AfrInput from '@/App/Components/Form/AfrInput.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

const text = defineModel({ type: String, default: '' });
const emit = defineEmits(['submit']);
const input = ref(null);

function clear() {
  text.value = '';
  input.value.focus();
  emit('submit');
}
</script>

<template>
  <form role="search" aria-label="Поиск по словарю" class="dictionary-search" @submit.prevent="emit('submit')">
    <DailyPracticeIcon class="search-icon" name="search" />
    <AfrInput ref="input" v-model="text" native-type="search" name="text" autocomplete="off" enterkeyhint="search"
      aria-label="Слово на французском или русском" placeholder="Слово или перевод">
      <template #suffix>
        <AfrCloseBtn v-if="text" aria-label="Очистить поиск" title="Очистить поиск" @click="clear" />
      </template>
    </AfrInput>
    <AfrButton native-type="submit" class="search-submit">Найти</AfrButton>
  </form>
</template>

<style scoped>
.dictionary-search { @apply flex items-center gap-1 rounded-xl bg-white p-1.5 text-sky-950 shadow-md; }
.dictionary-search:focus-within { @apply ring-2 ring-sky-300 ring-offset-2 ring-offset-sky-900; }
.search-icon { @apply ml-2 hidden text-sky-700 sm:block; }
.dictionary-search :deep(.afr-input-component) { @apply min-w-0 flex-1; }
.dictionary-search :deep(.afr-input) { @apply border-0; }
.dictionary-search :deep(input) { @apply min-h-11 w-full border-0 bg-transparent px-2 text-base outline-none ring-0 placeholder:text-slate-500; }
.dictionary-search :deep(input::-webkit-search-cancel-button) { display: none; }
.dictionary-search :deep(.afr-close-btn) { @apply text-slate-500 hover:bg-sky-50 hover:text-sky-900; }
.dictionary-search .search-submit { @apply min-h-11 rounded-lg border-0 bg-sky-800 px-4 font-semibold text-white hover:bg-sky-900 sm:px-6; }
</style>
