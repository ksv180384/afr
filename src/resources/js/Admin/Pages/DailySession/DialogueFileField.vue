<script setup>
import { ref } from 'vue';
import { Document, Headset, Upload } from '@element-plus/icons-vue';

defineProps({ audio: Boolean, accept: String, filename: String, disabled: Boolean });
const emit = defineEmits(['select']);
const upload = ref(null);
function select(item) {
  if (item.raw) emit('select', item.raw);
  upload.value?.clearFiles();
}
</script>
<template>
  <el-upload ref="upload" drag :auto-upload="false" :show-file-list="false" :accept="accept"
    :disabled="disabled" :aria-label="audio ? 'Выбрать аудиофайл' : 'Выбрать текстовый файл'" :on-change="select" class="file-field">
    <span class="file-icon" :class="{sound:audio}"><el-icon><component :is="audio ? Headset : Document" /></el-icon></span>
    <span class="file-description"><strong>{{ audio ? 'Загрузить аудио' : 'Загрузить текст' }}</strong>
      <small :title="filename">{{ filename || (audio ? 'WAV, MP3, M4A, OGG · до 5 минут' : 'TXT · UTF-8') }}</small></span>
    <el-icon class="upload-icon"><Upload /></el-icon>
  </el-upload>
</template>
<style scoped>
.file-field { min-width: 0; }
.file-field :deep(.el-upload) { display: block; width: 100%; }
.file-field :deep(.el-upload-dragger) { display: flex; gap: .75rem; align-items: center; padding: .85rem; text-align: left; border-radius: .65rem; }
.file-field :deep(.el-upload:focus-visible) { outline: 2px solid var(--el-color-primary); outline-offset: 3px; border-radius: .65rem; }
.file-icon { flex: none; display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border-radius: .6rem; color: #285d78; background: #e8f2f7; font-size: 1.15rem; }
.file-icon.sound { color: #705088; background: #f3ecf8; }
.file-description { flex: 1; min-width: 0; display: grid; gap: .2rem; }
.file-description strong { font-size: .9rem; font-weight: 600; }
.file-description small { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; color: var(--el-text-color-regular); font-size: .75rem; }
.upload-icon { flex: none; color: var(--el-text-color-secondary); }
</style>
