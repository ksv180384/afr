<script setup>
import { onMounted, onBeforeUnmount } from 'vue';
import { refreshCatalog } from '@/App/Components/Books/accountBookmarks.js';
import MiniLayout from '@/App/Layouts/MiniLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrCard from '@/App/Components/Card/AfrCard.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import ContinueReading from '@/App/Components/Books/ContinueReading.vue';
import { bookCovers } from '@/App/Components/Books/covers.js';

const props = defineProps({ pageSeo: Object, books: Array, authUser: Object });

function refresh() {
  if (props.authUser?.id) refreshCatalog(props.authUser.id, props.books);
}
onMounted(() => {
  window.addEventListener('focus', refresh);
  window.addEventListener('pageshow', refresh);
});
onBeforeUnmount(() => {
  window.removeEventListener('focus', refresh);
  window.removeEventListener('pageshow', refresh);
});
</script>
<template>
  <mini-layout :auth-user="authUser">
    <seo-head v-bind="pageSeo.head" />
    <main class="mx-auto grid max-w-4xl gap-4 px-3 py-6 sm:px-7 sm:py-10">
      <h1 class="text-2xl font-bold text-sky-950 sm:text-3xl">{{ pageSeo.h1 }}</h1>
      <afr-card v-for="book in books" :key="book.slug" class="book">
        <article class="grid items-center sm:grid-cols-[40%_1fr]">
          <img v-if="bookCovers.has(book.slug)" :src="bookCovers.get(book.slug)" alt="" class="w-full rounded-md" />
          <daily-practice-icon v-else name="book" class="mx-auto my-6 h-16 w-16 text-sky-700" />
          <div class="grid min-w-0 gap-1 px-3 py-4 sm:px-7">
            <p class="text-sm font-semibold text-sky-700">{{ book.author }}</p>
            <h2 class="text-2xl font-semibold text-sky-950">{{ book.title }}</h2>
            <p class="font-serif text-lg italic text-slate-600" lang="fr">{{ book.fr }}</p>
            <continue-reading :book="book" :user-id="authUser?.id" />
          </div>
        </article>
      </afr-card>
    </main>
  </mini-layout>
</template>
<style scoped>
.book { @apply rounded-xl border border-sky-100 bg-white shadow-sm; }
.book :deep(.body) { @apply rounded-xl bg-white; }
</style>
