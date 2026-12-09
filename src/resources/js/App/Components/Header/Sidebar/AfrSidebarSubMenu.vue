<script setup>
import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AfrTabs from '@/App/Components/Tabs/AfrTabs.vue';
import AfrTabPlane from '@/App/Components/Tabs/AfrTabPlane.vue';
import AfrMenuFullPage from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPage.vue';
import AfrMenuFullPageItem from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPageItem.vue';
import AfrSidebarMenu from './AfrSidebarMenu.vue';
import AfrSidebarWidgetsMenu from './AfrSidebarWidgetsMenu.vue';

const props = defineProps({
  user: { type: Object, default: null },
  menu: { type: Array, required: true },
  subMenu: { type: Array, default: null },
});
defineEmits(['open-widget']);

const page = usePage();
const activeTab = ref(props.subMenu?.length ? 'sub_menu' : (page.url.startsWith('/widget/') ? 'widgets' : 'menu'));
</script>

<template>
  <afr-tabs v-model="activeTab" position="bottom" class="drawer-tabs">
    <afr-tab-plane label="Меню" name="menu">
      <afr-sidebar-menu :menu="menu" :user="user" />
    </afr-tab-plane>
    <afr-tab-plane label="Тренажёры" name="widgets">
      <afr-sidebar-widgets-menu @open-widget="$emit('open-widget', $event)" />
    </afr-tab-plane>
    <afr-tab-plane v-if="subMenu?.length" label="Меню раздела" name="sub_menu">
      <nav aria-label="Меню раздела">
        <afr-menu-full-page variant="contents">
          <afr-menu-full-page-item v-for="item in subMenu" :key="item.href"
            :href="item.href" :title="item.title" :is-active="item.is_active">
            {{ item.title }}
          </afr-menu-full-page-item>
        </afr-menu-full-page>
      </nav>
    </afr-tab-plane>
  </afr-tabs>
</template>

<style scoped>
.drawer-tabs { @apply min-h-0 flex-1; }
.drawer-tabs :deep(.afr-tab-plane) { @apply overscroll-contain px-4 py-4; }
</style>
