<script setup>
import { computed } from 'vue';

const props = defineProps({ category: { type: String, default: '' } });
const categoryKey = computed(() => (props.category ?? '').trim().toLocaleLowerCase('ru').replace(/[\s‐‑‒–—-]+/gu, ' '));
const paperColors = new Map([
  ['маленький план', '#dcebe1'],
  ['на каждый день', '#f4e3cd'],
  ['юмор', '#f9dfcc'],
  ['культура', '#d9eaf1'],
  ['вдохновение', '#dceaf4'],
  ['загадка', '#e9e1ef'],
  ['мини история', '#e3e7ef'],
]);

const initials = computed(() => {
  const [first, second] = categoryKey.value.split(' ');
  const letters = second ? [...first].slice(0, 1).concat([...second].slice(0, 1)) : [...first].slice(0, 2);
  return letters.join('').toLocaleUpperCase('ru');
});
</script>

<template>
  <svg viewBox="0 0 44 50" fill="none" aria-hidden="true" focusable="false">
    <path d="M3 2h3q2 3 4 0h3q2 3 4 0h3q2 3 4 0h3q2 3 4 0h3q2 3 4 0h3v4q-3 2 0 4v3q-3 2 0 4v3q-3 2 0 4v3q-3 2 0 4v3q-3 2 0 4v3q-3 2 0 4v3h-3q-2-3-4 0h-3q-2-3-4 0h-3q-2-3-4 0h-3q-2-3-4 0h-3q-2-3-4 0H3v-3q3-2 0-4v-3q3-2 0-4v-3q3-2 0-4v-3q3-2 0-4v-3q3-2 0-4V9q3-2 0-4Z"
      fill="#fffdf5" stroke="#7193a6" stroke-width="1.2" stroke-linejoin="round"/>
    <rect x="7" y="7" width="30" height="36" rx="1" :fill="paperColors.get(categoryKey) ?? '#e4ebeb'"/>
    <g v-if="categoryKey === 'маленький план'" stroke-linecap="round" stroke-linejoin="round">
      <rect x="12" y="14" width="20" height="23" rx="2.5" fill="#fffdf5" stroke="#41645d" stroke-width="1.6"/>
      <path d="M12 17a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v3H12Z" fill="#568b7d"/>
      <path d="M17 12v5m10-5v5" stroke="#34564f" stroke-width="2.4"/>
      <path d="m16.7 27.3 3.6 3.6 7.1-7.5" stroke="#367363" stroke-width="2.8"/>
    </g>
    <g v-else-if="categoryKey === 'на каждый день'" stroke-linecap="round" stroke-linejoin="round">
      <path d="M18 18c-2-2 2-3 0-5m6 5c-2-2 2-4 0-6" stroke="#a97050" stroke-width="1.6"/>
      <path d="M27 21h3.1a3.7 3.7 0 0 1 0 7.4H27" stroke="#724533" stroke-width="2.3"/>
      <path d="M11.5 20.5h16.7v5.7a8.3 8.3 0 0 1-16.7 0Z" fill="#b96643" stroke="#80462f" stroke-width="1.4"/>
      <path d="M14 22.8h11.5" stroke="#edb38c" stroke-width="1.3"/>
      <path d="M10 34h21c-1.6 2.4-5.3 3.4-10.5 3.4S11.6 36.4 10 34Z" fill="#684d42"/>
    </g>
    <g v-else-if="categoryKey === 'юмор'">
      <path d="M34 22.5c0 6.1-4.9 10.1-11.9 10.1h-2.4l-6.5 4.1 1-6.3a9.2 9.2 0 0 1-4.1-7.9c0-6.1 5.2-10.2 11.9-10.2S34 16.4 34 22.5Z"
        fill="#f3b568" stroke="#895137" stroke-width="1.6" stroke-linejoin="round"/>
      <path d="M15.9 20.6q1.5-2.8 3.2 0m5.4 0q1.6-2.8 3.2 0" stroke="#633b32" stroke-width="1.6" stroke-linecap="round"/>
      <path d="M16.5 24h11c-.8 3.1-2.9 4.8-5.5 4.8s-4.7-1.7-5.5-4.8Z" fill="#643c36"/>
    </g>
    <g v-else-if="categoryKey === 'культура'">
      <circle cx="29.5" cy="15.2" r="4.3" fill="#e69a72"/>
      <path d="M7 32c5-3 9-2 14 0s10 2 16-2v13H7Z" fill="#abcbd6"/>
      <path d="M7 38c7-3 12-1 16-1s9-2 14-2v8H7Z" fill="#83acba"/>
      <path d="M21 11h1.2c.2 5.3 1 11.6 2.8 16.5l1 2.8c1.4 3.6 3.7 6.8 6.2 9H26c-.7-3-2.2-5.3-4.4-5.3s-3.8 2.3-4.5 5.3h-6c2.7-2.5 4.7-5.5 6.2-9l1.1-2.8C20 22.4 20.8 16.3 21 11Z" fill="#28536b"/>
      <path d="m21.6 22-1.6 5h3.2Zm0 6.9-2.3 2.6h4.6Z" fill="#d9eaf1"/>
      <path d="M21.6 9v3M18.5 27.5h6.2m-8.3 4.8h10.5" stroke="#234a60" stroke-width="1.4" stroke-linecap="round"/>
    </g>
    <g v-else-if="categoryKey === 'вдохновение'" stroke-linecap="round" stroke-linejoin="round">
      <path d="M13.1 20c0-5.3 3.7-9.2 8.9-9.2s8.9 3.9 8.9 9.2c0 4.5-4.4 8.9-6.7 11h-4.4c-2.3-2.1-6.7-6.5-6.7-11Z" fill="#db826a" stroke="#83564e" stroke-width="1.3"/>
      <path d="M22 10.8c-5.3 5.5-4.2 12.1-.6 20.2h1.2c3.6-8.1 4.7-14.7-.6-20.2Z" fill="#fff0c8"/>
      <path d="m19.8 31 1 3.6m3.4-3.6-1 3.6" stroke="#73594e" stroke-width="1.3"/>
      <path d="M19.2 34.3h5.6l-.6 3.4h-4.4Z" fill="#825e45"/>
    </g>
    <g v-else-if="categoryKey === 'загадка'">
      <path d="M12 21h6c1 0 1.4-.8.8-1.6a3.6 3.6 0 1 1 6 0c-.6.8-.2 1.6.8 1.6H31v5c0 1-.7 1.4-1.6.8a3.3 3.3 0 1 0 0 5.5c.9-.6 1.6-.2 1.6.8V36H12Z"
        fill="#8d7ba3" stroke="#554661" stroke-width="1.7" stroke-linejoin="round"/>
      <path d="M15 24v8.5" stroke="#bfb1ce" stroke-width="1.5" stroke-linecap="round"/>
    </g>
    <g v-else-if="categoryKey === 'мини история'" stroke-linejoin="round">
      <path d="M9.8 17.4c4.8-.7 8.1-.3 12.2 2.3 4.1-2.6 7.4-3 12.2-2.3v17.2c-4.8-.7-8.6-.1-12.2 2-3.6-2.1-7.4-2.7-12.2-2Z" fill="#466177"/>
      <path d="M11.5 15.1c4.1-.4 7.4.4 10.5 2.7 3.1-2.3 6.4-3.1 10.5-2.7v16.7c-4.3-.4-7.5.5-10.5 2.5-3-2-6.2-2.9-10.5-2.5Z" fill="#fff4d9" stroke="#4d6170" stroke-width="1.3"/>
      <path d="M22 18v15.3" stroke="#a89677" stroke-width="1.2"/>
      <path d="M26.3 16.1q1.6-.6 3.3-.7v8.2l-1.7-1.1-1.6 2Z" fill="#b5644d"/>
    </g>
    <g v-else-if="initials">
      <circle cx="22" cy="24.8" r="11.8" fill="#fffaf0" stroke="#78928d" stroke-width="1.3"/>
      <text x="22" y="25.2" fill="#3c635f" font-family="Georgia, serif" font-size="12" font-weight="bold"
        text-anchor="middle" dominant-baseline="central">{{ initials }}</text>
    </g>
    <g v-else stroke="#526f78" stroke-width="1.5" stroke-linejoin="round">
      <rect x="11.2" y="17.4" width="21.6" height="15.2" rx="1.6" fill="#fff8e9"/>
      <path d="m12 18.5 10 8.4 10-8.4"/>
    </g>
  </svg>
</template>
