<script setup>
import { ref } from 'vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrSelect from '@/App/Components/Form/Select/AfrSelect.vue';
import AfrOption from '@/App/Components/Form/Select/AfrOption.vue';
import PracticeErrorNotice from '@/App/Components/Learning/PracticeErrorNotice.vue';
import api from '@/App/Services/Api';
import AfrDialog from './AfrDialog.vue';

defineProps({
  title: { type: String, required: true },
  exercise: { type: Object, required: true },
  showTrigger: { type: Boolean, default: true },
});
const open = defineModel({ type: Boolean, default: false });
const dictionary = ref(null);
const pendingSource = ref(null);
const saveError = ref('');
const roundKey = ref(0);

function openExercise() {
  dictionary.value = null;
  saveError.value = '';
  open.value = true;
}

async function changeDictionary(source) {
  pendingSource.value = source;
  saveError.value = '';
  try {
    await api.word.setExerciseDictionary(source);
    dictionary.value = { ...dictionary.value, source };
    roundKey.value++;
  } catch {
    saveError.value = 'Не удалось сохранить выбор словаря. Попробуйте ещё раз.';
  } finally {
    pendingSource.value = null;
  }
}
</script>

<template>
  <div class="w-full">
    <afr-button v-if="showTrigger" type="primary" class="w-full py-2" aria-haspopup="dialog" @click="openExercise">
      {{ title }}
    </afr-button>
    <afr-dialog v-model="open" width="32rem">
      <template #header>
        <h2 tabindex="-1" autofocus class="outline-none">{{ title }}</h2>
      </template>
      <template v-if="dictionary?.has_personal" #header-actions>
        <afr-select
          aria-label="Словарь для упражнений"
          :model-value="pendingSource ?? dictionary.source"
          :disabled="pendingSource !== null"
          native
          compact
          @change="changeDictionary"
        >
          <afr-option value="personal" label="Личный словарь" />
          <afr-option value="site" label="Общий словарь" />
        </afr-select>
      </template>
      <practice-error-notice v-if="saveError" :message="saveError" />
      <component :is="exercise" :key="roundKey" @dictionary="dictionary = $event" />
    </afr-dialog>
  </div>
</template>
