<script setup>
defineProps({
  variant: { type: String, default: 'list' },
});
</script>

<template>
  <ul :class="`menu--${variant}`">
    <slot/>
  </ul>
</template>

<style scoped>
.menu--catalog {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
  gap: .75rem;
}

.menu--contents {
  display: grid;
  gap: .125rem;
}
</style>
