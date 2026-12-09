<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import ExerciseExample from './ExerciseExample.vue';
import { exampleDraft, packRule, ruleDraft } from './exerciseDraft';

const props = defineProps({ grammar: Object, recordings: Array });
const rules = ref(props.grammar.practice_rules.map(ruleDraft));
const selected = ref(0);
const rule = computed(() => rules.value[selected.value]);
const revision = ref(props.grammar.practice_revision);
const saving = ref(false);
const notice = ref('');
const errors = ref([]);
const saved = ref(JSON.stringify(rules.value.map(packRule)));
const dirty = computed(() => JSON.stringify(rules.value.map(packRule)) !== saved.value);
watch(dirty, changed => { if (changed) notice.value = ''; });

function addRule() {
  rules.value.push(ruleDraft());
  selected.value = rules.value.length - 1;
}

function removeRule() {
  rules.value.splice(selected.value, 1);
  selected.value = Math.max(0, Math.min(selected.value, rules.value.length - 1));
}

const fields = {
  instruction: 'Инструкция', explanation: 'Объяснение', hint: 'Подсказка', choices: 'Варианты',
  examples: 'Примеры', prompt: 'Задание', answer: 'Ответ', pieces: 'Части ответа',
  also: 'Допустимые ответы', lineup: 'Порядок финиша', recording: 'Озвучка',
};

async function save() {
  if (!dirty.value || saving.value) return;
  saving.value = true;
  errors.value = [];
  notice.value = '';
  const payload = rules.value.map(packRule);
  try {
    const { data } = await axios.put(route('admin.grammars.exercises.update', props.grammar.id),
      { rules: payload, revision: revision.value }, { headers: { Accept: 'application/json' } });
    if (!Number.isInteger(data?.revision)) throw new Error();
    revision.value = data.revision;
    saved.value = JSON.stringify(payload);
    notice.value = 'Упражнения сохранены.';
  } catch (error) {
    const response = error.response;
    if (response?.status === 422) {
      const entries = Object.entries(response.data.errors);
      errors.value = entries.map(([path, messages]) => {
        const [, index, field, number, child] = path.split('.');
        const location = index === undefined ? [] : ['Правило ' + (Number(index) + 1)];
        if (field === 'examples' && number !== undefined) location.push('пример ' + (Number(number) + 1));
        if (fields[child ?? field]) location.push(fields[child ?? field]);
        return [...location, messages[0]].join(' · ');
      });
      const first = entries[0]?.[0].match(/^rules\.(\d+)/);
      if (first) selected.value = Number(first[1]);
    } else {
      errors.value = [response?.status === 409 ? response.data.message : 'Не удалось сохранить упражнения. Проверьте соединение и вход в админку.'];
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <section class="section-card" aria-label="Упражнения темы">
    <el-form label-position="top" :disabled="saving" @submit.prevent="save">
      <div class="section-toolbar">
        <h2>Правила и примеры</h2>
        <el-button @click="addRule">Добавить правило</el-button>
      </div>
      <p v-if="!rule" class="muted">У этой темы пока нет упражнений.</p>
      <template v-else>
        <el-form-item label="Правило">
          <el-select v-model="selected" aria-label="Выберите правило">
            <el-option v-for="(item, index) in rules" :key="index" :value="index" :label="(index + 1) + '. ' + (item.instruction || 'Новое правило')" />
          </el-select>
        </el-form-item>
        <el-form-item label="Инструкция ученику"><el-input v-model="rule.instruction" /></el-form-item>
        <el-form-item label="Объяснение после ответа"><el-input v-model="rule.explanation" type="textarea" :rows="2" /></el-form-item>
        <el-form-item label="Подсказка (необязательно)"><el-input v-model="rule.hint" /></el-form-item>
        <el-form-item label="Формат ответа">
          <el-select v-model="rule.kind" aria-label="Формат ответа">
            <el-option value="input" label="Ввод ответа или сборка фразы" />
            <el-option value="choice" label="Выбор варианта" />
            <el-option value="listen" label="Аудирование чисел" />
          </el-select>
        </el-form-item>
        <el-form-item v-if="rule.kind === 'choice'" label="Варианты ответа, по одному на строку">
          <el-input v-model="rule.choices" type="textarea" :rows="3" />
        </el-form-item>
        <ExerciseExample v-for="(_, index) in rule.examples" :key="selected + '-' + index"
          v-model="rule.examples[index]" :number="index + 1" :kind="rule.kind" :recordings="recordings"
          @remove="rule.examples.splice(index, 1)" />
        <div class="exercise-tools">
          <el-button @click="rule.examples.push(exampleDraft())">Добавить пример</el-button>
          <el-button link type="danger" @click="removeRule">Удалить правило</el-button>
        </div>
      </template>
      <div class="save-bar">
        <el-button type="primary" native-type="submit" :disabled="!dirty" :loading="saving">Сохранить упражнения</el-button>
        <span role="status">{{ dirty ? 'Есть несохранённые изменения' : notice }}</span>
      </div>
      <ul v-if="errors.length" role="alert" class="errors"><li v-for="message in errors" :key="message">{{ message }}</li></ul>
    </el-form>
  </section>
</template>

<style scoped>
.exercise-tools, .save-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; }
.exercise-tools { justify-content: space-between; }
.save-bar { margin-top: 1rem; border-top: 1px solid var(--practice-border); padding-top: 1rem; }
.save-bar span { color: var(--practice-muted); font-size: .85rem; }
.errors { margin-top: .75rem; color: var(--el-color-danger-dark-2); }
</style>
