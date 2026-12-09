<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ words: Array });
</script>

<template>
  <section class="section-card" aria-labelledby="matches-heading">
    <div class="section-toolbar"><h2 id="matches-heading">Похожие записи</h2></div>
    <ul>
      <li v-for="word in words" :key="word.id">
        <Link :href="route('admin.dictionary.edit', word.id)" lang="fr">{{ word.word }}</Link>
        <span class="muted">{{ word.transcription }}</span>
        <span>{{ word.translation }}</span>
        <details v-if="word.example"><summary>Примеры употребления</summary><div v-html="word.example" /></details>
      </li>
    </ul>
  </section>
</template>

<style scoped>
li { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .75rem; padding: .6rem 0; border-top: 1px solid var(--practice-border); }
a { color: var(--practice-blue-hover); font-weight: 650; }
a:hover { text-decoration: underline; }
details { flex-basis: 100%; font-size: .85rem; }
summary { color: var(--practice-muted); cursor: pointer; }
</style>

