<script setup>
import { computed, onMounted, ref } from 'vue';
import { UploadFilled } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import Shell from './Shell.vue';
import BulkImport from './BulkImport.vue';
import DialogueImport from './DialogueImport.vue';
import Issues from './Issues.vue';
import { useOperation } from './useOperation';

defineProps({ authUser: Object, dialogueLessons: Array });
const tab = ref('single');
onMounted(() => { if (location.hash === '#dialogues') tab.value = 'dialogues'; });
const { busy: operationBusy, failure, run } = useOperation();
const bulkBusy = ref(false);
const dialogueBusy = ref(false);
const busy = computed(() => operationBusy.value || bulkBusy.value || dialogueBusy.value);
const file = ref(null);
const preview = ref(null);
const receipt = ref(null);
const canCommit = computed(() => preview.value?.valid && !receipt.value);
const selectFile = (upload) => { file.value = upload.raw; preview.value = null; receipt.value = null; failure.value = null; };
const inspect = async () => { const result = await run(() => api.dailyPractice.upload('imports/preview', file.value)); if (result) preview.value = result; };
const commit = async () => {
  if (!canCommit.value) return;
  const result = await run(() => api.dailyPractice.action('imports/' + preview.value.batch_id + '/commit', { token: preview.value.token, file_hash: preview.value.file_hash }));
  if (result) receipt.value = result;
};

const changeStatus = (ids, status) => run(() => api.dailyPractice.action('sessions/status', { version_ids: ids, status }));
</script>

<template>
  <shell :auth-user="authUser" title="Импорт" heading="Импорт материалов">
    <template #context><p>{{ tab === 'dialogues' ? 'Тексты и записи диалогов для занятий' : 'Загрузка и обновление занятий из JSON' }}</p></template>
    <template #summary>
      <a v-if="tab !== 'dialogues'" class="banner-link" href="/admin/daily-practice/templates/pre-a1-u01">Скачать образцы JSON</a>
      <div v-else class="section-stat"><span>Занятий для импорта</span><strong>{{ dialogueLessons.length.toLocaleString('ru-RU') }}</strong></div>
    </template>
    <el-tabs v-model="tab" class="section-tabs">
      <el-tab-pane label="Один пакет" name="single" :disabled="bulkBusy || dialogueBusy">
        <el-card class="panel" shadow="never">
          <h2 class="import-heading">Один пакет занятий</h2>
          <p class="muted">Проверьте файл перед импортом. Новые занятия появятся в черновиках, существующие сохранят свой статус.</p>
          <el-upload drag class="package-drop" :auto-upload="false" :show-file-list="false" accept=".json,application/json" :disabled="busy" :on-change="selectFile">
            <el-icon aria-hidden="true"><UploadFilled /></el-icon>
            <strong>{{ file?.name || 'Выберите или перетащите JSON-файл' }}</strong>
            <span v-if="file">Выбрать другой файл</span>
          </el-upload>
          <div class="actions">
            <el-button type="primary" :disabled="!file || busy" :loading="busy" @click="inspect">Проверить файл</el-button>
            <el-link href="/admin/daily-practice/templates/task-types">Все типы вопросов</el-link><el-link href="/admin/daily-practice/schema">Схема v1</el-link>
          </div>
          <template v-if="preview">
            <el-table :data="preview.plan.sessions" border stripe empty-text="В пакете нет занятий">
              <el-table-column prop="id" label="Занятие" min-width="200" />
              <el-table-column label="Действие" min-width="200"><template #default="{ row }">{{ row.action === 'replace' ? 'Заменить занятие' : 'Создать черновик' }}</template></el-table-column>
            </el-table>
            <p class="muted">Редакций уровня/темы: {{ preview.plan.catalog_revisions }}. Программ: {{ preview.plan.curricula.length }}.</p>
            <issues :report="preview" />
            <el-button type="success" :disabled="!canCommit || busy" @click="commit">Импортировать занятия</el-button>
          </template>
          <el-button v-if="receipt?.version_ids?.length" type="primary" :disabled="busy" @click="changeStatus(receipt.version_ids, 'published')">Опубликовать импортированные занятия</el-button>
          <el-alert v-if="receipt" class="panel" type="success" :closable="false" show-icon :title="'Импорт завершён. Создано: ' + receipt.created_version_ids.length + ', обновлено: ' + (receipt.updated_version_ids?.length ?? 0)" />
        </el-card>

        <issues :report="failure" />
      </el-tab-pane>
      <el-tab-pane label="Несколько пакетов" name="bulk" :disabled="operationBusy || dialogueBusy">
        <bulk-import :disabled="operationBusy" @busy="bulkBusy = $event" />
      </el-tab-pane>
      <el-tab-pane label="Диалоги" name="dialogues" :disabled="operationBusy || bulkBusy">
        <dialogue-import :lessons="dialogueLessons" :visible="tab === 'dialogues'" :local-generation="$page.props.local_pronunciation" @busy="dialogueBusy = $event" />
      </el-tab-pane>
    </el-tabs>
  </shell>
</template>
<style scoped>
.package-drop { margin-top: .8rem; }
.package-drop :deep(.el-upload-dragger) { display: grid; justify-items: center; gap: .45rem; padding: 1.4rem .8rem; border-radius: .75rem; background: var(--practice-bg); color: var(--practice-blue); }
.package-drop .el-icon { font-size: 1.7rem; }
.package-drop span { font-size: .8rem; }
</style>
