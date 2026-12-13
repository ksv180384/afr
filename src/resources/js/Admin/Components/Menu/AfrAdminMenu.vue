<script setup>
import { computed, ref } from 'vue';
import { ArrowDown, House, Search, TopRight } from '@element-plus/icons-vue';
import { activeMenuItem, filterMenu } from '@/Admin/Store/menu.js';
import AfrAdminMenuItem from './AfrAdminMenuItem.vue';

const props = defineProps({ currentRoute: String, mobile: Boolean });
defineEmits(['navigate']);

const search = ref('');
const searching = computed(() => Boolean(search.value.trim()));
const expanded = ref({});
const groups = computed(() => filterMenu(search.value));
const active = computed(() => activeMenuItem(props.currentRoute));
const isOpen = group => searching.value || (expanded.value[group.title] ?? group.items.includes(active.value));
</script>

<template>
  <nav class="admin-navigation" :class="{ 'mobile-navigation': mobile }" aria-label="Меню администратора">
    <el-input v-model="search" class="menu-search" :prefix-icon="Search" clearable
      placeholder="Поиск по меню" aria-label="Поиск по меню" />
    <div class="menu-sections">
      <section v-for="group in groups" :key="group.title" class="menu-group">
        <button type="button" class="group-title" :aria-expanded="isOpen(group)" :disabled="searching"
          @click="expanded[group.title] = !isOpen(group)">
          {{ group.title }}
          <el-icon v-if="!searching" aria-hidden="true"><ArrowDown /></el-icon>
        </button>
        <div v-if="isOpen(group)">
          <AfrAdminMenuItem v-for="item in group.items" :key="item.name" :item="item"
            :is-active="item === active" @click="$emit('navigate')" />
        </div>
      </section>
      <p v-if="!groups.length" class="no-results" role="status">Ничего не найдено</p>
    </div>
    <a class="site-link" href="/">
      <el-icon aria-hidden="true"><House /></el-icon>
      На сайт
      <el-icon aria-hidden="true"><TopRight /></el-icon>
    </a>
  </nav>
</template>

<style scoped>
.admin-navigation {
  --menu-strong: #fff;
  --menu-text: #e0eaf7;
  --menu-icon: #a7bfdc;
  --menu-muted: #9ab5d5;
  --menu-line: #ffffff21;
  --menu-hover: #ffffff10;
  --menu-focus: #91c6ff;
  display: flex;
  flex: 1;
  flex-direction: column;
  min-height: 0;
  padding: 1rem .8rem 0;
  font-family: system-ui, sans-serif;
}
.menu-search {
  --el-input-bg-color: var(--menu-hover);
  --el-input-border-color: var(--menu-line);
  --el-input-hover-border-color: var(--menu-muted);
  --el-input-focus-border-color: var(--menu-focus);
  --el-input-text-color: var(--menu-strong);
  --el-input-icon-color: var(--menu-icon);
  --el-input-placeholder-color: var(--menu-muted);
  --el-input-border-radius: .55rem;
  --el-input-height: 2.35rem;
  flex: none;
  margin-bottom: .6rem;
}
.menu-search :deep(.el-input__prefix) { font-size: 1.05rem; }
.menu-sections {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  scrollbar-width: thin;
  scrollbar-color: var(--menu-line) transparent;
  padding-bottom: .75rem;
}
.menu-group + .menu-group { margin-top: .45rem; border-top: 1px solid var(--menu-line); }
.group-title {
  display: flex;
  width: 100%;
  align-items: center;
  justify-content: space-between;
  min-height: 2.65rem;
  padding: .5rem .75rem;
  font-size: .72rem;
  font-weight: 680;
  letter-spacing: .085em;
  text-transform: uppercase;
  color: var(--menu-muted);
}
.group-title:enabled:hover { color: var(--menu-strong); }
.group-title .el-icon { font-size: .95rem; }
.group-title[aria-expanded="true"] .el-icon { transform: rotate(180deg); }
.site-link {
  display: flex;
  align-items: center;
  gap: .75rem;
  color: var(--menu-text);
  padding: 1rem .8rem;
  border-top: 1px solid var(--menu-line);
  font-size: .9rem;
  font-weight: 550;
}
.site-link .el-icon { font-size: 1.12rem; color: var(--menu-icon); }
.site-link .el-icon:last-child { margin-left: auto; font-size: 1rem; }
.site-link:hover { color: var(--menu-strong); background: var(--menu-hover); }
.site-link:focus-visible, .group-title:focus-visible { outline: 2px solid var(--menu-focus); outline-offset: -2px; border-radius: .55rem; }
.no-results { padding: .75rem; color: var(--menu-muted); font-size: .88rem; }
.mobile-navigation {
  --menu-strong: #102d50;
  --menu-text: #18344c;
  --menu-icon: #346598;
  --menu-muted: #526d88;
  --menu-line: #d7e4f2;
  --menu-hover: #f3f7fc;
  --menu-focus: #165ca7;
  padding: 0;
}
.mobile-navigation .menu-search { --el-input-height: 2.75rem; font-size: 1rem; }
.mobile-navigation .menu-sections { overflow: visible; }
.mobile-navigation .site-link { padding-bottom: 0; }
</style>
