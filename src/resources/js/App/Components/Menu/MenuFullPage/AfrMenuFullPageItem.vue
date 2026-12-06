<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
  href: { type: String, default: '' },
  title: { type: String, default: '' },
  isActive: Boolean,
  external: Boolean,
  target: { type: String, default: null },
});
</script>

<template>
<li>
  <component
    :is="external ? 'a' : Link"
    :href="href"
    :title="title"
    :aria-current="isActive ? 'page' : undefined"
    :target="target"
    :rel="external ? 'nofollow noopener noreferrer' : undefined"
  >
    <slot/>
  </component>
</li>
</template>

<style scoped>
.menu--list li {
  @apply text-center border-b border-solid border-sky-200 transition-transform duration-700;
}

.menu--list li:last-child {
  @apply !border-b-0;
}

.menu--list li > a {
  @apply py-2 inline-block;
}

.menu--list li:hover {
  @apply border-dashed border-sky-900 text-sky-800;
}

:is(.menu--catalog, .menu--contents) a {
  @apply flex h-full items-center rounded-lg text-sky-950;
  overflow-wrap: anywhere;
}

.menu--catalog a {
  @apply min-h-16 justify-between gap-5 border border-sky-200 bg-white px-5 py-3.5 font-semibold leading-snug shadow-sm;
}

.menu--catalog a::after {
  content: '';
  @apply size-2 shrink-0 rotate-45 border-r-2 border-t-2 border-sky-600;
}

.menu--contents a {
  @apply min-h-11 px-3 py-2 text-sm leading-snug;
}

:is(.menu--catalog, .menu--contents) a:hover {
  @apply border-sky-400 bg-sky-50 text-sky-800;
}

.menu--contents a[aria-current="page"] {
  @apply bg-sky-100 font-bold text-sky-900;
  box-shadow: inset 3px 0 #0284c7;
}

:is(.menu--catalog, .menu--contents) a:focus-visible {
  @apply outline outline-2 outline-offset-2 outline-sky-700;
}
</style>
