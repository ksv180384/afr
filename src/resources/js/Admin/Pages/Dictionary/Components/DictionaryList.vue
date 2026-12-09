<script setup>
import { Link } from '@inertiajs/vue3';
import { Headset } from '@element-plus/icons-vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';

defineProps({ words: Array, pagination: Object });
const audioStatus = ['Нет записей', '1 голос', '2 голоса'];
</script>

<template>
  <p v-if="!words.length" class="empty" role="status">По заданным условиям слов не найдено.</p>
  <template v-else>
    <div class="pager"><Pagination :current-page="pagination.current_page" :last-page="pagination.last_page" route-name="admin.dictionary" /></div>
    <table aria-label="Слова словаря">
      <thead><tr><th scope="col">Слово</th><th scope="col">Перевод</th><th scope="col">Часть речи</th><th scope="col">Озвучка</th></tr></thead>
      <tbody>
        <tr v-for="word in words" :key="word.id">
          <th scope="row">
            <Link class="word" :href="route('admin.dictionary.edit', word.id)" lang="fr">{{ word.word }}</Link>
            <span class="transcription">{{ word.transcription }}</span>
          </th>
          <td class="translation">{{ word.translation }}</td>
          <td class="part">{{ word.part_of_speech || '—' }}</td>
          <td class="audio-cell">
            <Link class="audio" :class="{ ready: word.voice_count }"
              :href="route('admin.dictionary.edit', { id: word.id, tab: 'audio' })" :aria-label="'Озвучка слова «' + word.word + '». ' + audioStatus[word.voice_count]">
              <el-icon aria-hidden="true"><Headset /></el-icon>{{ audioStatus[word.voice_count] }}
            </Link>
          </td>
        </tr>
      </tbody>
    </table>
    <div class="pager"><Pagination :current-page="pagination.current_page" :last-page="pagination.last_page" route-name="admin.dictionary" /></div>
  </template>
</template>

<style scoped>
table { width: 100%; text-align: left; border-collapse: collapse; }
th, td { padding: .65rem .8rem; }
thead { background: var(--practice-accent); font-size: .82rem; }
tbody tr { border-bottom: 1px solid var(--practice-border); }
tbody tr:hover, tbody tr:focus-within { background: var(--practice-bg); }
.word { color: var(--practice-blue-hover); font-weight: 650; }
.transcription { display: block; font-size: .82rem; font-weight: 400; color: var(--practice-muted); }
.part, .audio, .empty { color: var(--practice-muted); font-size: .85rem; }
.audio { display: inline-flex; gap: .4rem; align-items: center; white-space: nowrap; }
.audio.ready { color: var(--practice-blue-hover); }
a:hover, a:focus-visible { text-decoration: underline; }
.pager { display: flex; justify-content: flex-end; margin-block: .6rem; }
.empty { padding-block: 1rem; text-align: center; }
@container (max-width: 650px) {
  table, tbody { display: block; }
  thead { @apply sr-only; }
  tbody tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .15rem .5rem; padding: .65rem 0; align-items: center; }
  th, td { padding: 0; }
  .translation, .part { grid-column: 1; }
  .audio-cell { grid-column: 2; grid-row: 1 / 4; }
  .word, .audio { display: inline-flex; align-items: center; min-height: 44px; }
}
</style>
