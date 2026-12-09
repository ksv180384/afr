<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';

const props = defineProps({
  grammar: { type: Object, default: null },
  errors: { type: Object, default: {} },
});
const emit = defineEmits(['submit']);

const refForm = ref(null);
const form = useForm({
  title: props.grammar?.title || '',
  description: props.grammar?.description || '',
  content: props.grammar?.content || '',
  source: props.grammar?.source || '',
});
const rules = {
  title: [
    { required: true, message: 'Название не должно быть пустым', trigger: 'blur' },
    { min: 2, message: 'Название должно быть не менее 2-х символов', trigger: 'blur' },
  ],
  description: [
    { required: true, message: 'Описание не должно быть пустым', trigger: 'blur' },
    { min: 2, message: 'Описание должно быть не менее 2-х символов', trigger: 'blur' },
  ],
  content: [
    { required: true, message: 'Содержимое не должно быть пустым', trigger: 'blur' },
    { min: 2, message: 'Содержимое должно быть не менее 2-х символов', trigger: 'blur' },
  ],
};

function submit() {
  if (form.processing) return;
  refForm.value.validate(valid => {
    if (valid) emit('submit', form);
  });
}

</script>

<template>
  <el-form
    ref="refForm"
    :model="form"
    :rules="rules"
    label-position="top"
    @submit.prevent="submit"
  >
    <el-form-item label="Название темы" prop="title" :error="errors.title">
      <el-input v-model="form.title" />
    </el-form-item>
    <el-form-item label="Описание для поисковых систем" prop="description" :error="errors.description">
      <el-input v-model="form.description" type="textarea" :rows="2" />
    </el-form-item>
    <el-form-item label="Текст статьи (HTML)" prop="content" :error="errors.content">
      <el-input v-model="form.content" type="textarea" :rows="16" class="article-html" />
    </el-form-item>
    <el-form-item label="Источник" prop="source" :error="errors.source">
      <el-input v-model="form.source" type="textarea" :rows="2" />
    </el-form-item>
    <afr-input-error-message v-if="errors.error">{{ errors.error }}</afr-input-error-message>
    <div class="form-actions">
      <el-button native-type="submit" type="primary" :loading="form.processing">Сохранить</el-button>
      <span role="status">{{ form.recentlySuccessful ? 'Сохранено' : '' }}</span>
    </div>
  </el-form>
</template>

<style scoped>
.article-html :deep(textarea) { font-family: ui-monospace, monospace; line-height: 1.55; }
.form-actions { display: flex; align-items: center; gap: .75rem; }
.form-actions span { color: var(--el-text-color-regular); font-size: .85rem; }
</style>
