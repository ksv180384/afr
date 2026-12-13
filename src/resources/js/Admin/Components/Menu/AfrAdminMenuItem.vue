<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ item: { type: Object, required: true }, isActive: Boolean });
</script>

<template>
  <component :is="item.external ? 'a' : Link" :href="route(item.name)" class="menu-link"
    :aria-current="isActive ? 'page' : undefined">
    <el-icon aria-hidden="true"><component :is="item.icon" /></el-icon>
    {{ item.title }}
  </component>
</template>

<style scoped>
.menu-link {
  display: flex;
  align-items: center;
  gap: .75rem;
  min-height: 2.25rem;
  padding: .45rem .8rem;
  border-radius: .55rem;
  color: var(--menu-text);
  font-size: .9rem;
  line-height: 1.3;
  font-weight: 500;
}
.menu-link .el-icon { flex: none; font-size: 1.12rem; color: var(--menu-icon); }
.menu-link:hover { background: var(--menu-hover); color: var(--menu-strong); }
.menu-link[aria-current] { color: white; background: #2164b9; font-weight: 650; }
.menu-link:is(:hover, [aria-current]) .el-icon { color: inherit; }
.menu-link:focus-visible { outline: 2px solid var(--menu-focus); outline-offset: -2px; }
@media (max-width: 899px) {
  .menu-link { min-height: 2.75rem; font-size: 1rem; }
}
</style>
