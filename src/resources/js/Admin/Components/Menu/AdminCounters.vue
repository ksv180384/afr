<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ChatDotRound, DocumentChecked, Message } from '@element-plus/icons-vue';

const page = usePage();
const counters = computed(() => [
  {
    name: 'admin.posts', status: 'under-moderation', icon: DocumentChecked,
    title: 'Посты', description: 'Посты, ожидающие подтверждения', count: page.props.pendingPostsCount,
  },
  {
    name: 'admin.daily-practice.reports', status: 'open', icon: ChatDotRound,
    title: 'Практика', description: 'Обращения учеников со статусом «Новое»', count: page.props.openReportsCount,
  },
  {
    name: 'admin.feedback', status: 'unread', icon: Message,
    title: 'Обратная связь', description: 'Непрочитанные сообщения из формы обратной связи', count: page.props.unreadFeedbackCount,
  },
].filter(item => item.count != null));
</script>

<template>
  <nav class="counters" aria-label="На проверке">
    <el-tooltip v-for="item in counters" :key="item.name" placement="bottom-end" :content="item.description"
      :trigger="['hover', 'focus']" :trigger-keys="[]" :show-after="250" :hide-after="0"
      :popper-style="{ maxWidth: 'calc(100vw - 1.5rem)' }">
      <Link :href="route(item.name, { status: item.status })" class="counter"
        :aria-label="item.description + ' — ' + item.count">
        <el-icon aria-hidden="true"><component :is="item.icon" /></el-icon>
        <span class="counter-title">{{ item.title }}</span>
        <span class="count" :class="{ waiting: item.count > 0 }">{{ item.count.toLocaleString('ru-RU') }}</span>
      </Link>
    </el-tooltip>
  </nav>
</template>

<style scoped>
.counters, .counter { display: flex; align-items: center; flex: none; }
.counters { gap: .3rem; }
.counter {
  min-height: 2.75rem;
  padding: .35rem .65rem;
  gap: .45rem;
  border-radius: .65rem;
  color: #304d6b;
  font-size: .875rem;
  font-weight: 550;
}
.counter .el-icon { font-size: 1.25rem; color: #416589; }
.counter:hover, .counter:focus-visible { background: #eaf3ff; color: #114a89; }
.counter:focus-visible { outline: 2px solid #165ca7; }
.count {
  min-width: 1.45rem;
  padding: 0 .4rem;
  border-radius: 1rem;
  background: #eef3f8;
  color: #526882;
  text-align: center;
  font-size: .8rem;
  line-height: 1.45rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
.waiting { background: #165ca7; color: white; }
@media (max-width: 760px), (min-width: 900px) and (max-width: 1040px) {
  .counter-title { display: none; }
  .counter { gap: .3rem; padding-inline: .35rem; }
  .counters { gap: 0; }
}
@media (max-width: 400px) {
  .counter { gap: .2rem; padding-inline: .25rem; }
  .count { min-width: 1.2rem; padding-inline: .25rem; line-height: 1.2rem; font-size: .75rem; }
}
</style>
