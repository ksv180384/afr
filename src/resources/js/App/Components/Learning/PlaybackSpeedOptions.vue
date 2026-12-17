<script setup>
import AfrButton from '@/App/Components/Form/AfrButton.vue';

defineProps({ speeds: { type: Array, required: true }, speed: { type: Number, required: true } });
defineEmits(['select']);
</script>

<template>
  <div class="speed-options">
    <afr-button v-for="rate in speeds" :key="rate" class="speed-option" :aria-pressed="rate === speed" @click="$emit('select', rate)">
      {{ rate.toLocaleString('ru-RU') }}×
    </afr-button>
  </div>
</template>

<style scoped>
.speed-options {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(46px, 1fr));
  gap: 2px;
  padding: 3px;
  border: 1px solid #cadfd6;
  border-radius: 15px;
  background: #f0f7f3;
}
button.speed-option {
  min-width: 0;
  min-height: 44px;
  padding: 0 .1rem;
  border: 0;
  border-radius: 11px;
  background: transparent;
  color: #365e52;
  font-size: .875rem;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}
button.speed-option:hover { background: #deeee4; }
button.speed-option[aria-pressed="true"] { background: #28644f; color: #fff; font-weight: 750; box-shadow: inset 0 -2px 0 #194a3a; }
button.speed-option:focus-visible { outline: 2px solid #165ca7; outline-offset: 1px; }
.speed-options.sky { border-color:#bfdefa; background:#edf7ff; }
.sky .speed-option { color:#075985; }
.sky .speed-option:hover { background:#d6eafa; }
.sky .speed-option[aria-pressed=true] { color:white; background:#0369a1; box-shadow:inset 0 -2px 0 #075985; }
</style>
