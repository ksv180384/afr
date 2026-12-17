<script setup>
import { inject, shallowRef } from 'vue';
import AfrCard from '@/App/Components/Card/AfrCard.vue';
import AfrWordExerciseDialog from '@/App/Components/Dialog/AfrWordExerciseDialog.vue';
import AfrSidebarWidgetsMenu from '@/App/Components/Header/Sidebar/AfrSidebarWidgetsMenu.vue';
import PracticeErrorNotice from '@/App/Components/Learning/PracticeErrorNotice.vue';
import AfrVolume from '@/App/Components/Player/AfrVolume.vue';
import AfrWordDictionarySelect from './AfrWordDictionarySelect.vue';
import AfrWords from './AfrWords.vue';

const { training, source, saving, error, changeDictionary } = inject('homeWordTraining');
const selected = shallowRef(null);
</script>

<template>
  <afr-card class="word-training">
    <template #header>
      <h2>{{ source && source !== 'site' ? 'Вспомним слова' : 'Тренировка слов' }}</h2>
      <afr-volume show-value class="shrink-0" />
    </template>
    <p v-if="!training" class="text-sm text-slate-600" role="status">Подбираем слова…</p>
    <div v-else class="grid gap-3" :aria-busy="saving">
      <afr-word-dictionary-select v-if="training.dictionary.has_personal"
        :source="source" :disabled="saving" @change="changeDictionary" />
      <practice-error-notice v-if="error" :message="error" />
      <afr-words v-if="training.words.length" :key="training.dictionary.source" :words="training.words" prepare-audio />
      <p v-else class="text-sm text-slate-600" role="status">{{ source === 'difficult'
        ? 'В личном словаре пока нет слов с отметкой «Сложное».' : 'Пока нет слов для тренировки.' }}</p>
      <afr-sidebar-widgets-menu compact :disabled="saving || !training.words.length" @open-widget="selected = $event" />
    </div>
    <afr-word-exercise-dialog v-if="selected" :model-value="true" :show-trigger="false" :show-dictionary="false"
      :title="selected.title" :exercise="selected.exercise"
      @update:model-value="selected = null" />
  </afr-card>
</template>

<style scoped>
.word-training { @apply rounded-sm border border-sky-100 shadow-sm; }
.word-training :deep(.header) { @apply flex items-center justify-between gap-2 py-0 pl-4 pr-2 text-left text-lg font-bold normal-case text-sky-950; }
.word-training :deep(.body) { @apply px-4 pb-4 pt-2; }
</style>
