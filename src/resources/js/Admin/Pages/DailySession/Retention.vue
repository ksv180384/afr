<script setup>
import { ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import Shell from './Shell.vue';
import Pager from './Pager.vue';

const props = defineProps({ authUser: Object, candidates: Object, result: Object });
const form = useForm({ ids: [], confirmed: false });
const selected = ref([]);
const confirming = ref(false);
const dates = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Moscow' });
const formatDate = value => dates.format(new Date(value.replace(' ', 'T') + 'Z'));

function select(rows) {
  selected.value = rows;
  confirming.value = false;
  form.clearErrors();
}

watch(() => props.candidates, () => select([]));
function reset() {
  if (!confirming.value || !selected.value.length || form.processing) return;
  form.ids = selected.value.map(user => user.id);
  form.confirmed = true;
  form.post('/admin/daily-practice/retention/reset', { preserveState: 'errors', preserveScroll: true });
}
</script>
<template>
  <Shell :auth-user="authUser" title="Очистка практики" heading="Очистка практики">
    <template #context><p>Здесь можно сбросить практику пользователей, которые больше шести месяцев не заходили на сайт под своим аккаунтом.</p></template>
    <section class="section-card">
      <div class="section-toolbar">
        <h2>Пользователи с данными практики</h2>
        <Link as="button" type="button" href="/admin/daily-practice/retention?scan=1" class="el-button el-button--primary" :disabled="form.processing">
          {{ candidates ? 'Обновить список' : 'Найти пользователей' }}
        </Link>
      </div>
      <p class="muted">Срок отсчитывается от последнего посещения сайта. Для аккаунтов без известной истории отсчёт начался при установке обновления.</p>
      <p v-if="result" role="status">Аккаунтов с очищенной практикой — {{ result.cleared }}. <span v-if="result.skipped">Пропущено — {{ result.skipped }}. С момента поиска эти пользователи вернулись или их данные уже очищены.</span></p>
      <template v-if="candidates">
        <el-table :data="candidates.data" row-key="id" empty-text="Пользователей для очистки нет" @selection-change="select">
          <el-table-column type="selection" width="44" :selectable="() => !form.processing && !confirming" />
          <el-table-column label="Пользователь" min-width="130">
            <template #default="{ row }">{{ row.name }} <small>№ {{ row.id }}</small></template>
          </el-table-column>
          <el-table-column label="Начало отсчёта (МСК)" min-width="150">
            <template #default="{ row }">{{ formatDate(row.practice_retention_since) }}</template>
          </el-table-column>
          <el-table-column label="Данные практики" min-width="130">
            <template #default="{ row }">
              <template v-if="Number(row.runs_count) || Number(row.words_count)">Занятий — {{ row.runs_count }}<br>Слов — {{ row.words_count }}</template>
              <template v-else>Другие данные практики</template>
            </template>
          </el-table-column>
        </el-table>
        <Pager v-if="!confirming && !form.processing" :page="candidates" />
        <div v-if="candidates.data.length && !confirming" class="actions">
          <el-button type="danger" plain :disabled="!selected.length" @click="confirming = true">Обнулить выбранных ({{ selected.length }})</el-button>
        </div>
        <div v-if="confirming" class="confirmation" role="group" aria-labelledby="confirm-reset">
          <h3 id="confirm-reset">Обнулить практику {{ selected.length === 1 ? 'пользователя ' + selected[0].name : 'выбранных пользователей (' + selected.length + ')' }}?</h3>
          <p>Личный словарь, история и результаты занятий, настройки практики, данные переноса и обращения по занятиям будут удалены без возможности восстановления.</p>
          <div class="actions">
            <el-button :disabled="form.processing" @click="confirming = false">Отмена</el-button>
            <el-button type="danger" :loading="form.processing" @click="reset">Подтвердить сброс</el-button>
          </div>
        </div>
        <p v-for="(message, field) in form.errors" :key="field" role="alert">{{ message }}</p>
      </template>
    </section>
  </Shell>
</template>
<style scoped>
small { display: block; color: var(--practice-muted); }
.confirmation { margin-top: 1rem; padding: 1rem; border: 1px solid var(--el-color-danger-light-5); border-radius: .7rem; }
.confirmation h3 { font-weight: 600; }
</style>
