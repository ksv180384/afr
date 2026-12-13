<script setup>
import { ref, watch } from 'vue';
import { useMediaQuery, useStorage } from '@vueuse/core';
import { Expand, Fold } from '@element-plus/icons-vue';
import AdminCounters from '@/Admin/Components/Menu/AdminCounters.vue';
import AfrAdminMenu from '@/Admin/Components/Menu/AfrAdminMenu.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import brandMark from '@/App/Components/Header/Sidebar/assets/afr-monogram.svg';

defineProps({
  authUser: { type: Object, default: null },
  title: { type: String, default: null },
  fixedHeight: { type: Boolean, default: false },
});

const desktop = useMediaQuery('(min-width: 900px)');
const sidebarVisible = useStorage('afr:admin:sidebar-visible', true);
const mobileMenuOpen = ref(false);
watch(desktop, () => { mobileMenuOpen.value = false; });
</script>

<template>
  <div class="layout-admin" :class="{ 'layout-admin--fixed': fixedHeight }">
    <aside v-show="sidebarVisible" id="admin-sidebar" class="sidebar">
      <div class="sidebar-brand">
        <img :src="brandMark" alt="" width="44" height="34" />
        <div>ApprendreFr<span>Панель управления</span></div>
      </div>
      <AfrAdminMenu :current-route="route().current()" />
    </aside>

    <div class="content-container">
      <header class="admin-topbar">
        <button type="button" class="menu-button desktop-toggle" aria-controls="admin-sidebar"
          :aria-label="sidebarVisible ? 'Скрыть меню' : 'Показать меню'" :aria-expanded="sidebarVisible"
          @click="sidebarVisible = !sidebarVisible">
          <el-icon aria-hidden="true"><Fold v-if="sidebarVisible" /><Expand v-else /></el-icon>
        </button>
        <button type="button" class="menu-button mobile-toggle" aria-label="Открыть меню"
          aria-haspopup="dialog" :aria-expanded="mobileMenuOpen" @click="mobileMenuOpen = true">
          <el-icon aria-hidden="true"><Expand /></el-icon>
        </button>
        <div class="admin-topbar-title" :title="title">{{ title || 'Панель управления' }}</div>
        <AdminCounters />
      </header>
      <slot />
    </div>

    <AfrDialog v-model="mobileMenuOpen" width="26rem" scroll-body>
      <template #header>Панель управления</template>
      <AfrAdminMenu mobile :current-route="route().current()" @navigate="mobileMenuOpen = false" />
    </AfrDialog>
  </div>
</template>

<style scoped>
:global(body:has(.layout-admin)) { background: #e8eff7; }
.layout-admin {
  --header-height: 4rem;
  display: flex;
  max-width: 1440px;
  min-height: 100vh;
  margin: 0 auto;
  background: #f3f7fc;
}
.layout-admin--fixed { height: 100dvh; min-height: 0; overflow: hidden; }
.sidebar {
  position: sticky;
  top: 0;
  display: flex;
  flex: 0 0 16.5rem;
  flex-direction: column;
  height: 100dvh;
  background: #122e50;
  color: white;
}
.sidebar-brand, .admin-topbar {
  display: flex;
  align-items: center;
  height: var(--header-height);
  flex: none;
  font-family: system-ui, sans-serif;
}
.sidebar-brand {
  padding: 0 1.15rem;
  border-bottom: 1px solid #ffffff21;
  gap: .75rem;
  font-size: 1.13rem;
  font-weight: 720;
  line-height: 1.25;
  letter-spacing: -.025em;
}
.sidebar-brand span { display: block; font-size: .75rem; font-weight: 450; color: #b2c7df; letter-spacing: 0; }
.content-container { flex: 1; min-width: 0; }
.layout-admin--fixed .content-container { display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
.admin-topbar {
  position: sticky;
  top: 0;
  z-index: 30;
  gap: .6rem;
  padding: 0 1rem 0 .75rem;
  background: white;
  border-bottom: 1px solid #dce6f1;
}
.admin-topbar-title {
  flex: 1;
  min-width: 0;
  padding-left: 1rem;
  border-left: 1px solid #dce6f1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 1.08rem;
  font-weight: 650;
  color: #18344c;
}
.menu-button { display: grid; flex: none; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: .55rem; color: #416589; }
.menu-button .el-icon { font-size: 1.35rem; }
.menu-button:hover { color: #114a89; background: #eaf3ff; }
.menu-button:focus-visible { outline: 2px solid #165ca7; }
.mobile-toggle { display: none; }
@media (max-width: 899px) {
  .layout-admin { --header-height: 3.5rem; }
  .sidebar, .desktop-toggle { display: none; }
  .mobile-toggle { display: grid; }
  .admin-topbar { padding: 0 .5rem; gap: .25rem; }
  .admin-topbar-title { border: 0; padding: 0; font-size: 1rem; }
}
</style>
