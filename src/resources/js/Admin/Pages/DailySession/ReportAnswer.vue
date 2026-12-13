<script setup>
import { computed } from 'vue';
import { reportAnswerText, taskHelp } from '@/App/Learning/playerUi.js';

const props = defineProps({ answer: { type: Object, required: true }, task: Object });
const submitted = computed(() => reportAnswerText(props.task ?? {}, props.answer));
const question = computed(() => {
  const task = props.task;
  if (!task) return '';
  const prompt = task.prompt?.text;
  const blank = task.type === 'fill_blank' ? [task.text_before, '…', task.text_after].filter(Boolean).join(' ') : '';
  const lines = [task.instruction, taskHelp(task, prompt).prompt ? '' : prompt, task.audio_text, blank];
  return [...new Set(lines.filter(Boolean))].join('\n');
});
const expected = computed(() => {
  const task = props.task;
  if (!task) return '';
  if (task.correct_choice_id) return reportAnswerText(task, { choice_id: task.correct_choice_id });
  if (task.correct_pairs) return reportAnswerText(task, { pairs: task.correct_pairs });
  if (task.accepted_orders) return task.accepted_orders.map(token_ids => reportAnswerText(task, { token_ids })).filter(Boolean).join('\n');
  return task.accepted_answers?.join('\n') ?? '';
});
</script>

<template>
  <div class="report-answer">
    <dl>
      <div v-if="question" class="question">
        <dt>Задание</dt>
        <dd>{{ question }}</dd>
      </div>
      <div>
        <dt>Ответ ученика</dt>
        <dd v-if="submitted">{{ submitted }}</dd>
        <dd v-else-if="typeof answer.choice_id === 'string' && answer.choice_id">Вариант «{{ answer.choice_id }}» не найден в текущем задании.</dd>
        <dd v-else>Не удалось восстановить текст ответа по текущему заданию.</dd>
      </div>
      <div v-if="expected">
        <dt>Ответ в задании</dt>
        <dd>{{ expected }}</dd>
      </div>
    </dl>
    <p v-if="submitted && !answer.value" class="note">Текст ответа восстановлен по текущей версии задания.<template v-if="task?.lesson_updated"> После отправки обращения занятие обновляли.</template></p>
    <p v-else-if="task?.lesson_updated" class="note">Занятие обновляли после отправки обращения. Здесь показана текущая версия задания.</p>
  </div>
</template>

<style scoped>
.report-answer { min-width: 0; padding: .9rem 1rem; border-radius: .65rem; background: var(--practice-bg); }
dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .8rem 1.25rem; }
.question { grid-column: 1 / -1; padding-bottom: .75rem; border-bottom: 1px solid var(--practice-border); }
dt, .report-answer .note { color: var(--practice-muted); font-size: .82rem; }
dd { margin: .2rem 0 0; line-height: 1.5; font-weight: 600; white-space: pre-wrap; overflow-wrap: anywhere; }
.question dd { font-weight: 450; }
.report-answer .note { margin: .7rem 0 0; }
</style>
