<script setup>
import { ref, useId } from 'vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrTextarea from '@/App/Components/Form/AfrTextarea.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import { post } from '@/App/Services/Api/query';

const formId = useId();
const visible = ref(false);
const message = ref('');
const busy = ref(false);
const sent = ref(false);
const error = ref('');

async function submit() {
  if (busy.value || !message.value.trim()) return;
  busy.value = true;
  error.value = '';
  try {
    const result = await post('/feedback', { message: message.value.trim() });
    if (!result?.id) throw new Error();
    message.value = '';
    sent.value = true;
  } catch ({ response }) {
    if (response?.status === 429) error.value = 'Слишком много сообщений. Попробуйте ещё раз через минуту.';
    else if ([401, 419].includes(response?.status)) error.value = 'Сессия истекла. Скопируйте сообщение и войдите в аккаунт снова.';
    else error.value = response?.data?.errors?.message?.[0] ?? 'Не удалось отправить сообщение. Попробуйте ещё раз.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <button type="button" class="link feedback-link" aria-haspopup="dialog" @click="visible = true">
    <DailyPracticeIcon name="mail" /> Обратная связь
  </button>
  <AfrDialog v-model="visible" width="32rem" scroll-body @close="sent = false">
    <template #header>Обратная связь</template>
    <div v-if="sent" role="status" class="success">
      <DailyPracticeIcon name="check" />
      <p>Спасибо! Администрация сайта получила ваше сообщение.</p>
    </div>
    <form v-else :id="formId" class="feedback-form" @submit.prevent="submit">
      <p>Задайте вопрос, предложите улучшение или расскажите о проблеме на сайте.</p>
      <AfrTextarea :id="formId + '-message'" v-model="message" label="Ваше сообщение" rows="6"
        required maxlength="4000" autofocus :disabled="busy" placeholder="Напишите нам…"
        :aria-describedby="formId + '-count'" />
      <span :id="formId + '-count'" class="counter">{{ message.length }} / 4000</span>
      <p v-if="error" role="alert" class="text-red-700">{{ error }}</p>
    </form>
    <template #footer>
      <div class="feedback-actions">
        <AfrButton :disabled="busy" @click="visible = false">{{ sent ? 'Закрыть' : 'Отмена' }}</AfrButton>
        <AfrButton v-if="!sent" :form="formId" native-type="submit" type="primary" :loading="busy"
          :disabled="!message.trim()">Отправить</AfrButton>
      </div>
    </template>
  </AfrDialog>
</template>

<style scoped>
.feedback-link { @apply inline-flex items-center gap-1.5; }
.feedback-link svg { width: 1.15rem; height: 1.15rem; }
.feedback-form { @apply grid gap-3 text-sm; }
.feedback-form :deep(label) { @apply mb-1 block px-0 font-semibold; }
.feedback-form :deep(textarea) { @apply block py-2 text-base; }
.counter { @apply -mt-2 text-right text-xs tabular-nums text-slate-500; }
.feedback-actions { @apply flex justify-end gap-3; }
.feedback-actions button { @apply min-h-10 px-4; }
.feedback-actions button.type-primary:not(:disabled) { @apply bg-sky-700 hover:bg-sky-800; }
.success { @apply flex items-center gap-3 py-2 text-emerald-800; }
</style>
