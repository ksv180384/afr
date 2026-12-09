<script setup>
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Delete, Document, Headset, VideoPlay } from '@element-plus/icons-vue';
import api from '@/Admin/Services/Api';
import Shell from './Shell.vue';
import RowActions from './RowActions.vue';
import LessonFilters from './LessonFilters.vue';
import AdminInfo from './AdminInfo.vue';
import Issues from './Issues.vue';
import Pager from './Pager.vue';
import { useOperation } from './useOperation';
import { deleteContent } from './deleteContent';
import { sessionStatuses } from './editorUi';

const props = defineProps({ authUser: Object, versions: Array, paginate: Object, filters: Object, levels: Array });
const dialogueIndicators = [
  { field: 'has_dialogue_text', icon: Document, present: 'Есть текст диалога', missing: 'Нет текста диалога' },
  { field: 'has_dialogue_audio', icon: Headset, present: 'Есть аудиозапись диалога', missing: 'Нет аудиозаписи диалога' },
];
const { busy, failure, run } = useOperation();
const selected = ref([]);
const bulkStatus = ref('published');
watch(() => props.versions, () => { selected.value = []; });
const dateFormat = new Intl.DateTimeFormat('ru-RU', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Europe/Moscow',
});
const formatCreated = (_row, _column, value) => value ? dateFormat.format(new Date(value)) : '—';
const remove = row => run(() => deleteContent('sessions', row.session_id, row.title), true);
const changeStatus = (ids, status) => run(() => api.dailyPractice.action('sessions/status', { version_ids: ids, status }), true);
</script>
<template>
  <shell :auth-user="authUser" heading="Занятия" fixed-height>
    <template #summary><div class="section-stat"><span>В списке</span><strong>{{ paginate.total.toLocaleString('ru-RU') }}</strong></div></template>
    <issues :report="failure" />
    <el-card class="lessons-card" shadow="never">
      <lesson-filters :filters="filters" :levels="levels" />
      <div class="actions lesson-actions">
        <el-text>{{ selected.length ? 'Выбрано: ' + selected.length : 'Выберите занятия для смены статуса' }}</el-text>
        <admin-info label="Как опубликовать тему">
          <p>Чтобы опубликовать новую тему целиком, выделите галочками все её занятия, выберите «Опубликовано» и нажмите «Изменить статус выбранных». Предыдущие занятия из выбранной группы будут учтены автоматически.</p>
        </admin-info>
        <template v-if="selected.length">
          <el-select v-model="bulkStatus" aria-label="Статус выбранных занятий" style="width: 190px" :disabled="busy"><el-option v-for="status in sessionStatuses" :key="status.value" :value="status.value" :label="status.label" /></el-select>
          <el-button type="primary" :disabled="busy" :loading="busy" @click="changeStatus(selected, bulkStatus)">Изменить статус выбранных</el-button>
        </template>
      </div>
      <div class="lesson-table">
        <el-table height="100%" scrollbar-always-on :data="versions" row-key="id" empty-text="Занятия не найдены. Загрузите пакет или измените фильтры." @selection-change="rows => selected = rows.map(row => row.id)">
          <el-table-column type="selection" width="48" :selectable="() => !busy" />
          <el-table-column label="Занятие" min-width="220">
            <template #default="{ row }">
              <Link :href="'/admin/daily-practice/sessions/' + row.id" class="lesson-title">{{ row.title }}</Link>
              <div class="lesson-meta"><span>{{ row.external_id }}</span><Link :href="'/admin/daily-practice/sessions/' + row.id + '#dialogue'" class="dialogue-indicators">
                <span class="sr-only">Диалог занятия {{ row.external_id }}.</span>
                <span v-for="indicator in dialogueIndicators" :key="indicator.field" class="dialogue-indicator"
                  :class="{ missing: !row[indicator.field] }" :title="row[indicator.field] ? indicator.present : indicator.missing">
                  <el-icon :size="16" aria-hidden="true"><component :is="indicator.icon" /></el-icon>
                  <span class="sr-only">{{ row[indicator.field] ? indicator.present : indicator.missing }}.</span>
                </span>
              </Link></div>
            </template>
          </el-table-column>
          <el-table-column label="Уровень и тема" min-width="135"><template #default="{ row }"><strong>{{ row.level === 'PRE_A1' ? 'С нуля' : row.level }}</strong><div class="lesson-meta">{{ row.unit }}</div></template></el-table-column>
          <el-table-column label="Статус занятия" min-width="175"><template #default="{ row }"><el-select :model-value="row.status" :aria-label="'Статус занятия ' + row.external_id" :disabled="busy" @change="value => changeStatus([row.id], value)"><el-option v-for="status in sessionStatuses" :key="status.value" :value="status.value" :label="status.label" /></el-select></template></el-table-column>
          <el-table-column prop="steps" label="Вопросов" width="100" />
          <el-table-column prop="created_at" label="Создано" width="150" :formatter="formatCreated" />
          <el-table-column fixed="right" width="58" align="center">
            <template #default="{ row }">
              <row-actions :label="'Действия для ' + row.external_id" :disabled="busy">
                <el-dropdown-item :icon="VideoPlay" @click="router.visit('/admin/daily-practice/sessions/' + row.id + '/preview')">
                  Пройти тестовое занятие
                </el-dropdown-item>
                <el-dropdown-item :icon="Delete" class="delete-action" divided @click="remove(row)">Удалить</el-dropdown-item>
              </row-actions>
            </template>
          </el-table-column>
        </el-table>
      </div>
      <pager :page="paginate" :only="['versions', 'paginate']" />
    </el-card>
  </shell>
</template>
<style scoped>
.lesson-title { color: var(--practice-blue); font-weight: 620; text-decoration: none; }
.lesson-title:hover { text-decoration: underline; }
.lesson-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; color: var(--practice-muted); font-size: .76rem; }
.dialogue-indicators { display: flex; gap: .3rem; width: fit-content; margin: .2rem 0; border-radius: .35rem; text-decoration: none; }
.dialogue-indicators:focus-visible { outline: 2px solid var(--el-color-primary); outline-offset: 2px; }
.dialogue-indicator { position: relative; display: grid; place-items: center; width: 26px; height: 26px; border-radius: .35rem; color: var(--el-color-success-dark-2); background: var(--el-color-success-light-9); }
.dialogue-indicator.missing { color: var(--el-text-color-secondary); background: var(--el-fill-color-light); }
.dialogue-indicator.missing::after { content: ''; position: absolute; width: 19px; height: 2px; border-radius: 2px; background: currentColor; box-shadow: 0 -1px var(--el-fill-color-light); transform: rotate(-45deg); }
.lessons-card { flex: 1; min-height: 0; }
.lessons-card :deep(.el-card__body) {
  display: flex;
  flex-direction: column;
  height: 100%;
  padding: .75rem;
}
.lesson-actions.actions { flex-shrink: 0; margin: .65rem 0; padding: .45rem .65rem; background: var(--practice-bg); border-radius: .6rem; }
.lesson-table { flex: 1; min-height: 0; min-width: 0; }
.lessons-card :deep(.el-pagination) { flex-shrink: 0; margin: .6rem 0 0; }
.delete-action { color: var(--el-color-danger); }
</style>
