<script setup>
const example = defineModel({ type: Object, required: true });
defineProps({ number: Number, kind: String, recordings: Array });
defineEmits(['remove']);
</script>

<template>
  <fieldset class="example">
    <legend>Пример {{ number }}</legend>
    <el-form-item :label="kind === 'listen' ? 'Текст для аудирования' : 'Задание ученику'">
      <el-input v-model="example.prompt" lang="fr" type="textarea" :rows="2" />
    </el-form-item>
    <el-form-item v-if="kind === 'input'">
      <el-checkbox v-model="example.arrange">Собрать ответ из частей</el-checkbox>
    </el-form-item>
    <el-form-item v-if="kind === 'input' && example.arrange" label="Части ответа по порядку, по одной на строку">
      <el-input v-model="example.pieces" type="textarea" lang="fr" :rows="3" />
    </el-form-item>
    <el-form-item v-else :label="kind === 'listen' ? 'Правильный ответ цифрами' : 'Правильный ответ'">
      <el-input v-model="example.answer" lang="fr" />
    </el-form-item>
    <el-form-item v-if="kind === 'listen'" label="Озвучка">
      <el-select v-model="example.recording" aria-label="Озвучка">
        <el-option value="" label="Синтез речи" />
        <el-option v-for="name in recordings" :key="name" :value="name" :label="name" />
      </el-select>
    </el-form-item>
    <details class="extra" :open="Boolean(example.also || example.lineup) || undefined">
      <summary>Дополнительные поля</summary>
      <el-form-item v-if="kind !== 'choice' && !(kind === 'input' && example.arrange)" label="Другие допустимые ответы, по одному на строку">
        <el-input v-model="example.also" type="textarea" :rows="2" />
      </el-form-item>
      <el-form-item label="Порядок финиша, по одному имени на строку">
        <el-input v-model="example.lineup" type="textarea" :rows="2" />
      </el-form-item>
    </details>
    <el-button link type="danger" @click="$emit('remove')">Удалить пример</el-button>
  </fieldset>
</template>

<style scoped>
.example { min-width: 0; border: 1px solid var(--practice-border); border-radius: .7rem; margin: .85rem 0; padding: .8rem 1rem; }
legend { padding: 0 .4rem; font-weight: 650; color: var(--practice-ink); }
.extra { margin-bottom: .75rem; }
.extra summary { width: fit-content; margin-bottom: .6rem; color: var(--practice-blue); cursor: pointer; font-size: .85rem; }
</style>
