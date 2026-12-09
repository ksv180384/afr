<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { TopRight } from '@element-plus/icons-vue';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';

const props = defineProps({
  authUser: Object,
  grammars: { type: Array, required: true },
});

const withPractice = computed(() => props.grammars.filter(topic => topic.practice.examples > 0).length);
const plural = new Intl.PluralRules('ru');
const ruleForms = { one: 'правило', few: 'правила', many: 'правил' };
const exampleForms = { one: 'пример', few: 'примера', many: 'примеров' };
</script>

<template>
  <Shell :auth-user="authUser" title="Грамматика" heading="Грамматика" :show-practice-nav="false">
    <template #summary>
      <div class="section-stat"><span>Тем с практикой</span><strong>{{ withPractice }} из {{ grammars.length }}</strong></div>
    </template>

    <section class="section-card" aria-labelledby="topics-heading">
      <div class="section-toolbar">
        <h2 id="topics-heading">Каталог тем</h2>
        <el-button :tag="Link" :href="route('admin.grammars.create')" type="primary">Добавить тему</el-button>
      </div>
      <table v-if="grammars.length" class="topics" aria-labelledby="topics-heading">
        <thead>
          <tr><th scope="col">Тема</th><th scope="col">Практика</th><th scope="col"><span class="sr-only">Публичная страница</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="topic in grammars" :key="topic.id">
            <th scope="row">
              <Link class="topic-link" :href="route('admin.grammars.edit', topic.id)">{{ topic.title }}</Link>
            </th>
            <td class="practice">
              <template v-if="topic.practice.examples">
                <span>{{ topic.practice.rules }} {{ ruleForms[plural.select(topic.practice.rules)] }}</span> ·
                <span>{{ topic.practice.examples }} {{ exampleForms[plural.select(topic.practice.examples)] }}</span>
              </template>
              <template v-else>Нет упражнений</template>
            </td>
            <td class="public-page">
              <a :href="route('grammar.show', topic.id)" target="_blank" rel="noopener" :aria-label="'Открыть на сайте: ' + topic.title">
                Открыть на сайте <el-icon aria-hidden="true"><TopRight /></el-icon>
              </a>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else class="empty">Тем грамматики пока нет.</p>
    </section>
  </Shell>
</template>

<style scoped>
.topics { width: 100%; border-collapse: collapse; text-align: left; }
.topics th, .topics td { padding: .8rem .7rem; }
.topics thead { background: var(--practice-accent); font-size: .82rem; }
.topics th { font-weight: 650; }
.topics tbody tr { border-bottom: 1px solid var(--practice-border); }
.topics tbody tr:last-child { border-bottom: 0; }
.topics tbody tr:hover, .topics tbody tr:focus-within { background: var(--practice-bg); }
.topic-link, .public-page a { color: var(--practice-blue-hover); }
.topics a:hover, .topics a:focus-visible { text-decoration: underline; }
.practice, .empty { color: var(--practice-muted); font-size: .88rem; }
.practice span { white-space: nowrap; }
.public-page { text-align: right; }
.public-page a { display: inline-flex; align-items: center; gap: .3rem; white-space: nowrap; font-size: .85rem; }
.empty { text-align: center; padding: 1.5rem; }
@container (max-width: 580px) {
  .topics thead { @apply sr-only; }
  .topics, .topics tbody { display: block; }
  .topics tbody tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .15rem .5rem; align-items: center; padding: .65rem 0; border-top: 1px solid var(--practice-border); border-bottom: 0; }
  .topics td, .topics th { padding: 0; }
  .topics tbody th { grid-column: 1 / -1; }
  .topics a { display: inline-flex; align-items: center; min-height: 44px; }
}
</style>
