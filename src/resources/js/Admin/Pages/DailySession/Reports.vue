<script setup>
import { ref } from 'vue';
import { ArrowDown, ChatDotSquare, Delete } from '@element-plus/icons-vue';
import { Link, router } from '@inertiajs/vue3';
import api from '@/Admin/Services/Api';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import Shell from './Shell.vue';
import Issues from './Issues.vue';
import Pager from './Pager.vue';
import ReportAnswer from './ReportAnswer.vue';
import { useOperation } from './useOperation';

defineProps({ authUser: Object, reports: Object, filters: Object });
const drafts = ref({});
const reportToDelete = ref(null);
const statuses = [{ value: 'open', label: 'Новое' }, { value: 'in_review', label: 'В работе' }, { value: 'resolved', label: 'Решено' }, { value: 'dismissed', label: 'Отклонено' }];
const statusTypes = { open: 'primary', in_review: 'warning', resolved: 'success', dismissed: 'info' };
const dates = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Moscow' });
const formatDate = value => value ? dates.format(new Date(value)) : '';
const { busy, failure, run } = useOperation();
const update = (report) => run(() => api.dailyPractice.action('reports/' + report.id, drafts.value[report.id] ?? { status: report.status, editor_notes: report.editor_notes }), true);
const change = (report, field, value) => { drafts.value[report.id] = { ...(drafts.value[report.id] ?? { status: report.status, editor_notes: report.editor_notes }), [field]: value }; };

function deleteReport() {
  const id = reportToDelete.value;
  if (id === null || busy.value) return;
  reportToDelete.value = null;
  return run(async () => {
    const result = await api.dailyPractice.action('reports/' + id + '/delete', { confirmed: true });
    if (result?.deleted !== id) throw new Error('Не удалось подтвердить удаление обращения.');
    delete drafts.value[id];
    return result;
  }, true);
}
</script>
<template>
  <shell :auth-user="authUser" title="Обращения" heading="Обращения учеников">
    <template #summary><div class="section-stat"><span>В списке</span><strong>{{ reports.total.toLocaleString('ru-RU') }}</strong></div></template>
    <issues :report="failure" />
    <section class="section-card">
      <div class="section-toolbar">
        <h2>Сообщения о занятиях</h2>
        <el-select class="report-filter" aria-label="Статус обращения" :model-value="filters.status || ''" clearable placeholder="Все статусы"
          @change="value => router.get('/admin/daily-practice/reports', value ? { status: value } : {})">
          <el-option v-for="status in statuses" :key="status.value" :value="status.value" :label="status.label" />
        </el-select>
      </div>
      <details v-for="row in reports.data" :key="row.id" class="report">
        <summary>
          <div class="report-meta">
            <el-tag :type="statusTypes[row.status] || 'info'" size="small" round>{{ statuses.find(status => status.value === row.status)?.label || row.status }}</el-tag>
            <span>№ {{ row.id }}</span><time :datetime="row.created_at">{{ formatDate(row.created_at) }}</time>
          </div>
          <span class="report-preview">{{ row.text }}</span>
          <small>{{ row.session?.external_id || 'Занятие № ' + row.session_id }} · {{ row.task_id || 'Всё занятие' }}</small>
          <el-icon class="report-chevron" aria-hidden="true"><ArrowDown /></el-icon>
        </summary>
        <div class="report-detail">
          <Link :href="'/admin/daily-practice/sessions/' + row.session_id" class="el-link el-link--primary">Открыть занятие</Link>
          <ReportAnswer v-if="row.answer_snapshot" :answer="row.answer_snapshot" :task="row.answer_task" />
          <el-form label-position="top" @submit.prevent="update(row)">
            <el-form-item label="Статус"><el-select :model-value="drafts[row.id]?.status ?? row.status" :disabled="busy" @change="value => change(row, 'status', value)"><el-option v-for="status in statuses" :key="status.value" :value="status.value" :label="status.label" /></el-select></el-form-item>
            <el-form-item label="Заметка редактора"><el-input :model-value="drafts[row.id]?.editor_notes ?? row.editor_notes" type="textarea" :rows="3" maxlength="10000" :disabled="busy" @update:model-value="value => change(row, 'editor_notes', value)" /></el-form-item>
            <div class="report-actions">
              <el-button native-type="submit" type="primary" :disabled="busy">Сохранить</el-button>
              <el-button native-type="button" type="danger" plain :icon="Delete" :disabled="busy" @click="reportToDelete = row.id">Удалить обращение</el-button>
            </div>
          </el-form>
        </div>
      </details>
      <div v-if="!reports.data.length" class="reports-empty">
        <el-icon aria-hidden="true"><ChatDotSquare /></el-icon>
        <p>{{ filters.status ? 'По этому статусу обращений нет' : 'Обращений пока нет' }}</p>
        <el-button v-if="filters.status" link type="primary" @click="router.get('/admin/daily-practice/reports')">Показать все обращения</el-button>
      </div>
      <pager :page="reports" />
    </section>
    <afr-dialog :model-value="reportToDelete !== null" width="28rem" @close="reportToDelete = null">
      <template #header>Удалить обращение № {{ reportToDelete }}?</template>
      <p>Восстановить обращение и заметку редактора будет нельзя. Занятие и прогресс ученика сохранятся.</p>
      <template #footer>
        <div class="report-actions">
          <el-button @click="reportToDelete = null">Отмена</el-button>
          <el-button type="danger" :disabled="busy" @click="deleteReport">Удалить</el-button>
        </div>
      </template>
    </afr-dialog>
  </shell>
</template>
<style scoped>
.report-filter { width: 13rem; max-width: 100%; }
.report { margin-top: .6rem; border: 1px solid var(--practice-border); border-radius: .7rem; }
.report summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .35rem .7rem; padding: .8rem 1rem; cursor: pointer; list-style: none; }
.report summary::-webkit-details-marker { display: none; }
.report summary:hover, .report[open] summary { background: var(--practice-bg); border-radius: .7rem; }
.report summary:focus-visible { outline: 2px solid var(--practice-blue); }
.report-meta, .report summary small { grid-column: 1; color: var(--practice-muted); font-size: .77rem; }
.report-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem .6rem; }
.report-preview { grid-column: 1; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-weight: 580; }
.report[open] .report-preview { display: block; white-space: pre-wrap; }
.report-chevron { grid-column: 2; grid-row: 1 / 4; color: var(--practice-blue); }
.report[open] .report-chevron { transform: rotate(180deg); }
.report-detail { display: grid; gap: .8rem; padding: 1rem; border-top: 1px solid var(--practice-border); }
.report-detail > .el-link { justify-self: start; }
.report-detail .el-select { width: 14rem; max-width: 100%; }
.report-actions { display: flex; flex-wrap: wrap; gap: .75rem; }
.report-actions .el-button { margin: 0; }
.reports-empty { display: grid; justify-items: center; padding: 2rem 1rem; border-radius: .7rem; background: var(--practice-bg); color: var(--practice-muted); }
.reports-empty .el-icon { font-size: 1.65rem; color: var(--practice-blue); }
</style>
