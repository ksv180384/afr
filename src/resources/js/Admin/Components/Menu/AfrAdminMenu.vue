<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import menu from '@/Admin/Store/menu.js';

import AfrAdminMenuItem from '@/Admin/Components/Menu/AfrAdminMenuItem.vue';
const page = usePage();

</script>

<template>
<div class="menu-admin">
  <div>
    <template v-if="menu">
      <afr-admin-menu-item>
        <a href="/">На сайт</a>
      </afr-admin-menu-item>
      <afr-admin-menu-item
        v-for="menuItem in menu"
        :key="menuItem.name"
        :is-active="route().current(menuItem.activeRoute ?? menuItem.name)"
      >
        <Link :href="route(menuItem.name)">
          <span>{{ menuItem.title }}</span>
          <span v-if="menuItem.name === 'admin.posts' && page.props.pendingPostsCount != null" class="post-count"
            :class="{ waiting: page.props.pendingPostsCount > 0 }" :title="'Ожидают подтверждения: ' + page.props.pendingPostsCount">
            <span class="sr-only">Ожидают подтверждения: </span>{{ page.props.pendingPostsCount }}
          </span>
        </Link>
      </afr-admin-menu-item>
    </template>
  </div>

  <div class="mt-8 px-2">
    <afr-admin-menu-item>
      Анекдоты
    </afr-admin-menu-item>
  </div>
</div>
</template>

<style scoped>
:deep(.link-item a){
  @apply px-2 py-1.5 text-sky-900 hover:bg-blue-200 cursor-pointer w-full flex items-center justify-between gap-2
  transition ease-in-out duration-500;
}
.post-count { min-width: 1.65rem; padding: .05rem .45rem; border-radius: 1rem; text-align: center; background: #eaf3ff; color: #475f75; font-size: .75rem; font-weight: 650; font-variant-numeric: tabular-nums; }
.post-count.waiting { background: #165ca7; color: white; }
</style>
