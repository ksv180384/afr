<script setup>
import MiniLayout from '@/App/Layouts/MiniLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrMenuFullPage from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPage.vue';
import AfrMenuFullPageItem from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPageItem.vue';

defineProps({
  authUser: { type: Object, default: null },
  menu: { type: Array, default: [] },
});

const titlePage = `Грамматика Французского языка`;
</script>

<template>
  <mini-layout
    :auth-user="authUser"
  >
    <seo-head
      :title="titlePage"
      description="Грамматика Французского языка - правила, объяснения, примеры"
    />

    <main class="grammar-index">
      <header class="grammar-cover">
        <h1 id="grammar-title">{{ titlePage }}</h1>
      </header>

      <nav aria-labelledby="grammar-title">
        <afr-menu-full-page variant="catalog">
          <afr-menu-full-page-item
            v-for="menuItem in menu" :key="menuItem.id"
            :href="route('grammar.show', { id: menuItem.id })"
            :title="menuItem.title"
          >
            {{ menuItem.title }}
          </afr-menu-full-page-item>
        </afr-menu-full-page>
      </nav>
    </main>
  </mini-layout>
</template>

<style scoped>
.grammar-index {
  @apply mx-auto max-w-6xl px-3 pb-10 pt-4 sm:px-6 sm:pt-6;
}

.grammar-cover {
  @apply relative isolate mb-4 flex min-h-32 items-center overflow-hidden rounded-xl bg-sky-950 px-5 py-6 text-white sm:mb-6 sm:min-h-44 sm:px-9;
}

.grammar-cover::before {
  content: '';
  position: absolute;
  inset: 0 0 0 32%;
  z-index: -1;
  background: linear-gradient(90deg, #082f49, #082f4970 55%, transparent),
    url('../../Components/Learning/assets/daily-practice-paris.webp') center 53% / cover;
}

.grammar-cover h1 {
  max-width: 17ch;
  font-size: clamp(1.6rem, 3.8vw, 2.75rem);
  @apply font-bold leading-tight tracking-tight;
}

@media (max-width: 639px) {
  .grammar-cover::before {
    background-image: linear-gradient(90deg, #082f49, #082f49b8 72%, #082f4940),
      url('../../Components/Learning/assets/daily-practice-paris.webp');
  }
}
</style>

