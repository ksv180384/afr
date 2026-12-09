<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import api from '@/Admin/Services/Api';
import DictionarySearchList from './DictionarySearchList.vue';

const props = defineProps({ word: Object, partOfSpeeches: Array });
const form = useForm({
  id_part_of_speech: props.word?.id_part_of_speech ?? null,
  word: props.word?.word ?? '',
  translation: props.word?.translation ?? '',
  transcription: props.word?.transcription ?? '',
  example: props.word?.example ?? '',
});
const matches = ref([]);
const searchError = ref('');
watch(() => form.word, (value, previous, onCleanup) => {
  matches.value = [];
  searchError.value = '';
  if (value.trim().length < 2 || value === props.word?.word) return;
  let current = true;
  const timer = setTimeout(async () => {
    try {
      const result = await api.dictionary.filter({ text: value.trim() });
      if (current) matches.value = result.words.filter(item => item.id !== props.word?.id);
    } catch {
      if (current) searchError.value = 'Не удалось проверить похожие слова.';
    }
  }, 300);
  onCleanup(() => { current = false; clearTimeout(timer); });
});

function save() {
  const url = props.word ? route('admin.dictionary.update', props.word.id) : route('admin.dictionary.store');
  form.post(url, { preserveScroll: true });
}
</script>

<template>
  <section class="section-card" aria-labelledby="word-form-heading">
    <div class="section-toolbar"><h2 id="word-form-heading">Данные слова</h2></div>
    <el-form label-position="top" :model="form" @submit.prevent="save">
      <div class="fields">
        <el-form-item label="Французское слово или выражение" required :error="form.errors.word">
          <el-input v-model="form.word" lang="fr" required minlength="2" />
        </el-form-item>
        <el-form-item label="Перевод" required :error="form.errors.translation">
          <el-input v-model="form.translation" required minlength="2" />
        </el-form-item>
        <el-form-item label="Транскрипция" required :error="form.errors.transcription">
          <el-input v-model="form.transcription" required minlength="2" />
        </el-form-item>
        <el-form-item label="Часть речи" :error="form.errors.id_part_of_speech">
          <el-select v-model="form.id_part_of_speech" clearable filterable placeholder="Выберите часть речи">
            <el-option v-for="item in partOfSpeeches" :key="item.id" :label="item.title" :value="item.id" />
          </el-select>
        </el-form-item>
      </div>
      <el-form-item label="Примеры употребления" required :error="form.errors.example">
        <el-input v-model="form.example" type="textarea" :rows="5" required minlength="2" />
      </el-form-item>
      <div class="save">
        <el-button type="primary" native-type="submit" :loading="form.processing">Сохранить</el-button>
        <span v-if="form.recentlySuccessful" role="status">Изменения сохранены</span>
      </div>
    </el-form>
  </section>
  <DictionarySearchList v-if="matches.length" :words="matches" />
  <p v-if="searchError" class="muted" role="status">{{ searchError }}</p>
</template>

<style scoped>
.fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1rem; }
.save { display: flex; align-items: center; gap: .75rem; }
.save span { color: var(--practice-muted); font-size: .85rem; }
@container (max-width: 550px) { .fields { grid-template-columns: 1fr; } }
</style>
