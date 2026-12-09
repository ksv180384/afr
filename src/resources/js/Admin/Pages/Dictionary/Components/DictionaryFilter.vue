<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Search } from '@element-plus/icons-vue';

const props = defineProps({ partOfSpeeches: Array, query: Object });
const text = ref(props.query.text ?? '');
const part = ref(Number(props.query.part_of_speeches) || null);
let timer;

function search() {
  clearTimeout(timer);
  const filters = {};
  if (text.value.trim()) filters.text = text.value.trim();
  if (part.value) filters.part_of_speeches = part.value;
  router.get(route('admin.dictionary'), filters, { preserveState: true, preserveScroll: true, replace: true });
}
function scheduleSearch() {
  clearTimeout(timer);
  timer = setTimeout(search, 300);
}
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <form class="word-filters" role="search" @submit.prevent="search">
    <el-input v-model="text" clearable maxlength="255" :prefix-icon="Search" aria-label="Поиск по словарю"
      placeholder="Слово, перевод или пример" @input="scheduleSearch" />
    <el-select v-model="part" clearable filterable placeholder="Все части речи" aria-label="Часть речи" @change="search">
      <el-option v-for="item in partOfSpeeches" :key="item.id" :label="item.title" :value="item.id" />
    </el-select>
  </form>
</template>

<style scoped>
.word-filters { display: grid; grid-template-columns: minmax(12rem, 2fr) minmax(9rem, 1fr); gap: .6rem; margin-bottom: 1rem; }
@container (max-width: 470px) { .word-filters { grid-template-columns: 1fr; } }
</style>
