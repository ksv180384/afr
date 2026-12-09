<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import GrammarForm from '@/Admin/Pages/Grammar/Components/GrammarForm.vue';
import GrammarExercises from './Components/GrammarExercises.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  grammar: { type: Object, default: null },
  errors: { type: Object, default: {} },
  recordings: { type: Array, required: true },
});
const tab = ref('article');

function submit(form) {
  form.post(route('admin.grammars.update', props.grammar.id), { preserveScroll: true });
}
</script>

<template>
  <Shell :auth-user="authUser" title="Редактирование темы грамматики" :heading="grammar.title" :show-practice-nav="false">
    <template #summary>
      <Link class="banner-link" :href="route('admin.grammars')">К списку тем</Link>
      <a class="banner-link" :href="route('grammar.show', grammar.id)" target="_blank" rel="noopener">Открыть на сайте ↗</a>
    </template>
    <el-tabs v-model="tab" class="section-tabs">
      <el-tab-pane name="article" label="Статья">
        <section class="section-card" aria-labelledby="editor-heading">
          <div class="section-toolbar"><h2 id="editor-heading">Редактирование темы</h2></div>
          <GrammarForm :key="grammar.id" :grammar="grammar" :errors="errors" @submit="submit" />
        </section>
      </el-tab-pane>
      <el-tab-pane name="exercises" label="Упражнения" lazy>
        <GrammarExercises :key="grammar.id" :grammar="grammar" :recordings="recordings" />
      </el-tab-pane>
    </el-tabs>
  </Shell>
</template>

