<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, Message } from '@element-plus/icons-vue';
import ru from 'element-plus/es/locale/lang/ru';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';
import Pager from '@/Admin/Pages/DailySession/Pager.vue';

defineProps({ authUser: Object, messages: Object, status: String });

const filters = [
  { value: null, label: 'Все' },
  { value: 'unread', label: 'Непрочитанные' },
  { value: 'read', label: 'Прочитанные' },
];
const dates = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Moscow' });
const updating = ref(null);

function changeStatus(item) {
  if (updating.value !== null) return;
  updating.value = item.id;
  router.post(route('admin.feedback.read', item.id), { read: !item.read_at }, {
    preserveScroll: true,
    onFinish: () => { updating.value = null; },
  });
}
</script>

<template>
  <Head title="Обратная связь" />
  <AdminLayout :auth-user="authUser" title="Обратная связь">
    <main class="feedback">
      <header class="inbox-header">
        <div>
          <h1>Обратная связь</h1>
          <p>Сообщения пользователей с сайта</p>
        </div>
        <nav class="filters" aria-label="Фильтр сообщений">
          <Link v-for="filter in filters" :key="filter.value ?? 'all'"
            :href="route('admin.feedback', filter.value ? { status: filter.value } : {})"
            :aria-current="status === filter.value ? 'page' : undefined">{{ filter.label }}</Link>
        </nav>
      </header>
      <div v-if="messages.data.length" class="inbox">
        <article v-for="item in messages.data" :key="item.id" :class="{ unread: !item.read_at }">
          <header class="sender">
            <h2>{{ item.user?.name || 'Пользователь' }}</h2>
            <a v-if="item.user?.email" :href="'mailto:' + item.user.email">{{ item.user.email }}</a>
            <time :datetime="item.created_at">{{ dates.format(new Date(item.created_at)) }}</time>
          </header>
          <p class="message">{{ item.message }}</p>
          <footer class="actions">
            <span class="state">{{ item.read_at ? 'Прочитано' : 'Не прочитано' }}</span>
            <el-button :icon="item.read_at ? Message : Check" :type="item.read_at ? 'default' : 'primary'"
              plain :loading="updating === item.id" :disabled="updating !== null" @click="changeStatus(item)">
              {{ item.read_at ? 'Отметить непрочитанным' : 'Отметить прочитанным' }}
            </el-button>
          </footer>
        </article>
      </div>
      <div v-else class="empty">
        <el-icon aria-hidden="true"><Message /></el-icon>
        <p v-if="status === 'unread'">Непрочитанных сообщений нет</p>
        <p v-else-if="status === 'read'">Прочитанных сообщений пока нет</p>
        <p v-else>Сообщений пока нет</p>
        <Link v-if="status" :href="route('admin.feedback')">Показать все сообщения</Link>
      </div>
      <el-config-provider :locale="ru">
        <Pager :page="messages" />
      </el-config-provider>
    </main>
  </AdminLayout>
</template>

<style scoped>
.feedback { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.15rem; padding: clamp(.85rem, 2.5vw, 2rem); color: #18344c; }
.inbox-header, .sender, .actions, .filters { display: flex; flex-wrap: wrap; align-items: center; }
.inbox-header, .actions { justify-content: space-between; gap: .75rem; }
h1 { font-size: 1.6rem; font-weight: 720; letter-spacing: -.025em; }
.inbox-header p, .state, time, .empty { color: #526882; font-size: .88rem; }
.filters, .inbox, .empty { border: 1px solid #dce6f1; border-radius: .85rem; background: white; }
.filters { padding: .25rem; gap: .2rem; }
.filters a { padding: .55rem .85rem; border-radius: .6rem; font-size: .86rem; font-weight: 550; color: #416589; }
.filters a:hover { background: #eaf3ff; }
.filters a[aria-current] { background: #165ca7; color: white; }
.inbox { overflow: hidden; }
article { display: grid; gap: 1rem; padding: clamp(1rem, 2vw, 1.5rem); }
article + article { border-top: 1px solid #dce6f1; }
.unread { box-shadow: inset 3px 0 #2164b9; }
.sender { gap: .2rem .8rem; overflow-wrap: anywhere; }
h2 { font-size: 1.04rem; font-weight: 650; }
.sender a, .empty a { color: #165ca7; font-size: .9rem; }
.sender a:hover, .empty a:hover { text-decoration: underline; }
time { margin-left: auto; font-size: .8rem; }
.message { line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; }
.state { display: inline-flex; gap: .45rem; align-items: center; font-size: .81rem; }
.unread .state { font-weight: 600; color: #165ca7; }
.unread .state::before { content: ''; width: .5rem; height: .5rem; border-radius: 50%; background: #2164b9; }
.unread .el-button { --el-button-text-color: #165ca7; --el-button-hover-bg-color: #165ca7; }
.empty { display: grid; justify-items: center; gap: .65rem; padding: 3rem 1rem; text-align: center; }
.empty .el-icon { font-size: 2rem; }
.feedback :deep(.el-pagination) { max-width: 100%; overflow-x: auto; }
@media (max-width: 600px) {
  .filters { width: 100%; }
  .filters a { flex: 1 0 auto; text-align: center; padding: .65rem .25rem; font-size: .79rem; }
  .sender { display: grid; }
  time { margin-left: 0; }
  .actions .el-button { min-height: 2.5rem; }
}
</style>
