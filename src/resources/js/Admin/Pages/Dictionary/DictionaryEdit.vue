<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import Pronunciation from '@/Admin/Pages/DailySession/Pronunciation.vue';
import DictionaryForm from './Components/DictionaryForm.vue';

const props = defineProps({ authUser: Object, word: Object, partOfSpeeches: Array, rows: Array, local_pronunciation: Boolean, query: Object });
const tab = ref(props.query.tab === 'audio' ? 'audio' : 'details');
</script>

<template>
  <Shell :auth-user="authUser" title="Редактирование слова" :heading="word.word" :show-practice-nav="false">
    <template #context><p>{{ word.translation }}</p></template>
    <template #summary>
      <Link class="banner-link" :href="route('admin.dictionary')">К списку слов</Link>
      <a class="banner-link" :href="route('dictionary.show', word.id)" target="_blank" rel="noopener">Открыть на сайте ↗</a>
    </template>
    <el-tabs v-model="tab" class="section-tabs">
      <el-tab-pane name="details" label="Карточка слова">
        <DictionaryForm :key="word.id" :word="word" :part-of-speeches="partOfSpeeches" />
      </el-tab-pane>
      <el-tab-pane name="audio" label="Озвучка" lazy>
        <p v-if="rows[0]?.read_only" class="muted">Запись используется в занятиях старших уровней и доступна только для прослушивания.</p>
        <Pronunciation v-if="tab === 'audio'" :key="word.word" dictionary :word-id="word.id" :rows="rows"
          :local_pronunciation="local_pronunciation && !rows[0]?.read_only" />
      </el-tab-pane>
    </el-tabs>
  </Shell>
</template>
