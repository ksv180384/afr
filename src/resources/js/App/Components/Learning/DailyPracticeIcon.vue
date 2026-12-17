<script setup>
defineProps({ name: { type: String, required: true } });

const paths = {
  home: ['m3 10 9-7 9 7', 'M5 9v12h5v-7h4v7h5V9'],
  gamepad: ['M7 6h10c2 0 3 2 4 7l.5 3c.4 3-2 4-4 2l-3-3h-5l-3 3c-2 2-4.4 1-4-2l.5-3c1-5 2-7 4-7Z', 'M6 10v4m-2-2h4m7-1h.01m3 2h.01'],
  pencil: ['m4 15 11-11a2 2 0 0 1 5 5L9 20l-6 1 1-6Z', 'm13 6 5 5'],
  headphones: ['M4 14v-3a8 8 0 0 1 16 0v3', 'M4 12h3v8H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 1-2Zm16 0h-3v8h2a2 2 0 0 0 2-2v-4a2 2 0 0 0-1-2Z'],
  'letter-a': ['m6 19 6-14 6 14', 'M8 14h8'],
  'letters-abc': ['m1.5 17 3-10 3 10m-5-3h4', 'M10 17V7h2.5a2.5 2.5 0 0 1 0 5H10m2.5 0a2.5 2.5 0 0 1 0 5H10', 'M22.5 8a3 3 0 0 0-5 2v4a3 3 0 0 0 5 2'],
  'bulb-off': ['m3 3 18 18', 'M9 18c0-3-4-4-4-9q0-1 .3-2', 'M9 2.7A7 7 0 0 1 19 9c0 2.5-1 4-2.2 5.4', 'M9 18h6M10 21h4'],
  star: ['m12 3 2.8 5.7 6.3.9-4.6 4.4 1.1 6.3-5.6-3-5.6 3 1.1-6.3L2.9 9.6l6.3-.9Z'],
  help: ['M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2-3 4', 'M12 17h.01', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
  info: ['M12 11v5M12 8h.01', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
  settings: ['M4 7h16M4 17h16', 'M8 4v6M16 14v6'],
  reset: ['M3 10a9 9 0 1 1 1 7', 'M3 4v6h6'],
  progress: ['M3 13h4v8H3zM10 8h4v13h-4zM17 3h4v18h-4z'],
  bookmark: ['M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1Z'],
  book: ['M12 5v16M12 5C9 2 5 2 2 3v16c3-1 7-1 10 2 3-3 7-3 10-2V3c-3-1-7-1-10 2Z', 'M6 7v7M18 7v7'],
  message: ['M21 11c0 5-4 8-9 8H8l-5 3 1-6a8 8 0 0 1-2-5c0-5 4-8 10-8s9 3 9 8Z'],
  eye: ['M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z', 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
  mail: ['M3 5h18v14H3z', 'm3 6 9 7 9-7'],
  clock: ['M12 7v5l4 3', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
  calendar: ['M4 5h16v16H4zM8 2v6M16 2v6M4 10h16', 'M8 14h2M14 14h2M8 17h2M14 17h2'],
  list: ['M3 4h2v2H3zM3 11h2v2H3zM3 18h2v2H3zM9 5h12M9 12h12M9 19h12'],
  chevron: ['m9 5 7 7-7 7'],
  play: ['m9 5 11 7-11 7Z'],
  skip: ['M5 5.5v13L15 12Z', 'M19 5v14'],
  'repeat-one': ['M18 2l3 3-3 3M21 5H8a5 5 0 0 0-5 5M6 22l-3-3 3-3M3 19h13a5 5 0 0 0 5-5', 'm10.5 10 2-1.6v7'],
  wave: ['M3 10v4M7.5 6v12M12 3v18M16.5 7v10M21 10v4'],
  languages: ['M2 5h12m-6-3v3M5 8c1 3 4 6 7 7M12 5c-1 6-5 10-10 12m10 5 5-13 5 13m-8-4h6'],
  check: ['m5 12 4 4L19 6'],
  lock: ['M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4'],
  circle: ['M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z'],
  close: ['m6 6 12 12M18 6 6 18'],
  search: ['M21 21l-5-5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
  dash: ['M6 12h12'],
  pause: ['M8 5v14M16 5v14'],
  flame: ['M12 2c1 6-7 7-7 13a7 7 0 0 0 14 0c0-3-1-6-3-8 0 3-2 4-2 4s2-5-2-9Z'],
  snowflake: ['M12 2v20M3.3 7l17.4 10M3.3 17 20.7 7', 'm9 4 3 3 3-3M9 20l3-3 3 3M3.5 10 8 9l-1-4m10 14-1-4 4.5-1M7 19l1-4-4.5-1M17 5l-1 4 4.5 1'],
  bulb: ['M9 17c0-3-4-4-4-9a7 7 0 0 1 14 0c0 5-4 6-4 9Z', 'M10 20h4m-3 2h2'],
  volume: ['M3 9h4l5-4v14l-5-4H3Z', 'M16 8a6 6 0 0 1 0 8M19 5a10 10 0 0 1 0 14'],
  muted: ['M3 9h4l5-4v14l-5-4H3Z', 'm16 9 6 6m-6 0 6-6'],
};
</script>

<template>
  <svg class="daily-practice-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <path v-for="(path, index) in paths[name]" :key="index" :d="path" />
  </svg>
</template>

<style scoped>
.daily-practice-icon { width: 22px; height: 22px; flex-shrink: 0; }
</style>
