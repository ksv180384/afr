<script setup>
import { inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

import AfrMenuSimpleItem from '@/App/Components/Menu/MenuSimple/AfrMenuSimpleItem.vue';

defineProps({
  menu: { type: Array, required: true },
  horizontal: Boolean,
});
const page = usePage();
const route = inject('route');
const isCurrent = item => route().current(item.name) &&
  (page.props.query?.status || null) === (item.params?.status || null);
</script>

<template>
<nav class="afr-menu-simple" :class="{ 'menu-horizontal': horizontal }" aria-label="Статус поста">
  <template v-for="menuItem in menu" :key="menuItem.title">
    <afr-menu-simple-item>
      <Link
        :href="route(menuItem.name, menuItem.params)"
        :aria-current="isCurrent(menuItem) ? 'page' : undefined"
        :class="{ active: isCurrent(menuItem) }"
      >
        {{ horizontal && menuItem.shortTitle ? menuItem.shortTitle : menuItem.title }}
      </Link>
    </afr-menu-simple-item>
  </template>
</nav>
</template>

<style scoped>
.afr-menu-simple{
  @apply py-4;
}

:deep(.afr-menu-simple-item a){
  @apply px-3 py-1 block text-sky-800;
}

:deep(.afr-menu-simple-item a.active){
  @apply bg-sky-100;
}
.menu-horizontal { @apply flex flex-wrap items-center gap-1 p-0; }
.menu-horizontal :deep(a) {
  @apply flex min-h-11 items-center justify-center rounded-lg px-3 text-sm text-slate-600 hover:bg-slate-100;
}
.menu-horizontal :deep(a.active) { @apply bg-sky-100 font-semibold text-sky-950; }
.menu-horizontal :deep(a:focus-visible) { @apply outline-2 outline-offset-2 outline-sky-700; }
@media (max-width: 639px) {
  .menu-horizontal { @apply grid; grid-template-columns: minmax(0, .85fr) minmax(0, 1.15fr); }
  .menu-horizontal :deep(a) { @apply px-1; }
}
</style>
