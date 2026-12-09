<script setup>
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { ArrowDown, ArrowRight, ArrowUp, Search } from '@element-plus/icons-vue';
import Pagination from '@/App/Components/Pagination/Pagination.vue';
import UserPage from './Components/UserPage.vue';
import AccountStatus from './Components/AccountStatus.vue';

const props = defineProps({ authUser: Object, users: Array, pagination: Object, filters: Object });
const fixedHeight = useMediaQuery('(min-width: 900px) and (min-height: 560px)');
const search = ref('');
const status = ref('');
const sort = ref('created_at');
const direction = ref('desc');
watch(() => props.filters, filters => {
  search.value = filters.search || '';
  status.value = filters.status || '';
  sort.value = filters.sort || 'created_at';
  direction.value = filters.direction || 'desc';
}, { immediate: true });

const statuses = [['', 'Все'], ['active', 'Активные'], ['blocked', 'Заблокированные']];
const sorts = [['created_at', 'Дата регистрации'], ['name', 'Имя'], ['email', 'Email'], ['rang', 'Ранг'],
  ['email_verified_at', 'Дата подтверждения'], ['avatar', 'Аватар']];

function load() {
  router.get(route('admin.users'), {
    search: search.value.trim() || undefined, status: status.value || undefined,
    sort: sort.value, direction: direction.value,
  }, { preserveState: true, replace: true });
}

function setStatus(value) {
  status.value = value;
  load();
}
function reverseSort() {
  direction.value = direction.value === 'asc' ? 'desc' : 'asc';
  load();
}
</script>

<template>
  <UserPage :auth-user="authUser" title="Пользователи" :fixed-height="fixedHeight">
    <template #summary><div class="section-stat"><span>{{ filters.search || filters.status ? 'Найдено' : 'Всего аккаунтов' }}</span><strong>{{ pagination.total.toLocaleString('ru-RU') }}</strong></div></template>
    <section class="section-card directory" :class="{ 'directory--fixed': fixedHeight }" aria-label="Каталог пользователей">
      <form class="search-bar" role="search" @submit.prevent="load">
        <el-input v-model="search" :prefix-icon="Search" clearable aria-label="Имя или email" placeholder="Поиск по имени или email" @clear="load" />
        <el-button type="primary" native-type="submit">Найти</el-button>
      </form>
      <div class="controls">
        <div class="status-tabs" role="group" aria-label="Состояние аккаунта">
          <button v-for="[value, label] in statuses" :key="value" type="button" :aria-pressed="status === value" @click="setStatus(value)">{{ label }}</button>
        </div>
        <div class="sorting">
          <select v-model="sort" aria-label="Сортировать по" @change="load">
            <option v-for="[value, label] in sorts" :key="value" :value="value">{{ label }}</option>
          </select>
          <button type="button" :aria-label="direction === 'desc' ? 'Сортировать по возрастанию' : 'Сортировать по убыванию'" :title="direction === 'desc' ? 'По убыванию' : 'По возрастанию'" @click="reverseSort">
            <el-icon><component :is="direction === 'desc' ? ArrowDown : ArrowUp" /></el-icon>
          </button>
        </div>
      </div>
      <ul v-if="users.length" class="user-list">
        <li v-for="row in users" :key="row.id">
          <Link :href="route('admin.user.show', row.id)" class="user-row">
            <div class="person">
              <img :src="row.avatar_link" width="42" height="42" loading="lazy" alt="" />
              <div><strong>{{ row.name }}</strong><span>{{ row.email || 'Email не указан' }}</span></div>
            </div>
            <div class="row-status"><AccountStatus :blocked="row.is_ban" /><span>{{ row.rang?.title || 'Без ранга' }}</span></div>
            <div class="dates"><span>Регистрация · {{ row.created_at || '—' }}</span><span>{{ row.email_verified_at ? 'Email подтверждён · ' + row.email_verified_at : 'Email не подтверждён' }}</span></div>
            <el-icon class="open-profile" aria-hidden="true"><ArrowRight /></el-icon>
          </Link>
        </li>
      </ul>
      <p v-else class="empty" role="status">Пользователи не найдены. Измените запрос или выберите другой статус.</p>
      <Pagination v-if="pagination.last_page > 1" class="list-pages" :current-page="pagination.current_page" :last-page="pagination.last_page" :per-page="pagination.per_page" :total="pagination.total" route-name="admin.users" />
    </section>
  </UserPage>
</template>

<style scoped>
.directory { padding-bottom: .65rem; }
.directory--fixed { display: flex; flex-direction: column; min-height: 0; margin-bottom: 0; }
.directory--fixed .user-list { min-height: 0; overflow-y: auto; }
.directory--fixed .list-pages, .directory--fixed .controls, .directory--fixed .search-bar { flex: none; }
.search-bar, .controls, .sorting, .status-tabs, .person { display: flex; align-items: center; }
.search-bar { gap: .55rem; }
.search-bar :deep(.el-input__wrapper), .search-bar .el-button { min-height: 42px; }
.controls { gap: .7rem; flex-wrap: wrap; justify-content: space-between; padding-block: .9rem; }
.status-tabs { flex-wrap: wrap; gap: .15rem; padding: 3px; border-radius: .65rem; background: var(--practice-bg); border: 1px solid var(--practice-border); }
.status-tabs button, .sorting button, .sorting select { color: var(--practice-muted); font: inherit; font-size: .82rem; }
.status-tabs button { padding: .45rem .7rem; border-radius: .45rem; }
.status-tabs button[aria-pressed="true"] { background: white; color: var(--practice-blue-hover); box-shadow: 0 1px 4px #123e7528; font-weight: 650; }
.sorting { gap: .25rem; }
.sorting select, .sorting button { border: 1px solid var(--practice-border); border-radius: .5rem; background-color: white; min-height: 36px; }
.sorting select { padding-block: .3rem; padding-left: .55rem; }
.sorting button { display: grid; place-items: center; width: 36px; }
.user-list { list-style: none; margin: 0; padding: 0; }
.user-row { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(7.5rem, .7fr) minmax(10rem, 1fr) 1rem; align-items: center; gap: .85rem; padding: .85rem .5rem; border-top: 1px solid var(--practice-border); color: inherit; }
.user-row:hover, .user-row:focus-visible { background: var(--practice-bg); }
.person { gap: .7rem; min-width: 0; }
.person img { width: 42px; height: 42px; flex: none; border-radius: .75rem; background: var(--practice-accent); object-fit: cover; }
.person strong { display: block; color: var(--practice-blue-hover); }
.person span, .dates span, .row-status > span:last-child { display: block; color: var(--practice-muted); font-size: .78rem; }
.row-status, .dates { display: grid; justify-items: start; gap: .25rem; }
.open-profile { color: var(--practice-blue); }
.empty { padding: 2rem .5rem; text-align: center; color: var(--practice-muted); }
.list-pages { margin: .75rem 0 0 auto; }
@container (max-width: 640px) {
  .user-row { grid-template-columns: minmax(0, 1fr) auto; gap: .45rem .5rem; }
  .row-status { justify-items: end; }
  .dates { grid-column: 1 / -1; }
  .open-profile { display: none; }
}
@container (max-width: 440px) {
  .status-tabs button { padding-inline: .5rem; }
  .user-row { padding-inline: 0; }
  .controls { align-items: flex-start; }
}
</style>
