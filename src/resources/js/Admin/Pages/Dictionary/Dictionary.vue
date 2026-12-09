<script setup>
import { Link } from '@inertiajs/vue3';
import { Microphone, Plus } from '@element-plus/icons-vue';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import DictionaryFilter from './Components/DictionaryFilter.vue';
import DictionaryList from './Components/DictionaryList.vue';

defineProps({ authUser: Object, filter: Object, words: Array, pagination: Object, query: Object });
</script>

<template>
  <Shell :auth-user="authUser" title="Словарь" heading="Словарь" :show-practice-nav="false">
    <template #summary>
      <Link class="banner-link" :href="route('dictionary')">Открыть на сайте ↗</Link>
    </template>
    <section class="section-card" aria-labelledby="word-list-heading">
      <div class="section-toolbar">
        <h2 id="word-list-heading">Каталог слов <span class="count">{{ pagination.total.toLocaleString('ru-RU') }}</span></h2>
        <div class="catalog-actions">
          <el-button :tag="Link" :href="route('admin.dictionary.pronunciation.index')" :icon="Microphone">Озвучка словаря</el-button>
          <el-button :tag="Link" :href="route('admin.dictionary.create')" type="primary" :icon="Plus">Добавить слово</el-button>
        </div>
      </div>
      <DictionaryFilter :part-of-speeches="filter.part_of_speeches" :query="query" />
      <DictionaryList :words="words" :pagination="pagination" />
    </section>
  </Shell>
</template>

<style scoped>
.catalog-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
.count { margin-left: .3rem; color: var(--practice-muted); font-size: .85rem; font-weight: 500; }
</style>


