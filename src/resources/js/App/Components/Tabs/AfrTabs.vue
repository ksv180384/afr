<script setup>
import { useSlots, computed } from 'vue';

const model = defineModel();
defineProps({
  position: { type: String, default: 'top' },
});
const slots = useSlots();
const slotsDefault = computed(() => {
  return slots.default().filter(item => item.props);
});

const changeTab = (tabName) => {
  model.value = tabName;
}
</script>

<template>
<div class="afr-tabs" :class="{ 'afr-tabs--bottom': position === 'bottom' }">
  <div v-if="position === 'top'" class="afr-tabs-header" role="group" aria-label="Разделы">
    <template v-for="tab in slotsDefault" :key="tab.props.name">
      <button
        type="button" class="afr-tabs-header-btn"
        :class="{ 'is-active-tab': tab.props.name === model }"
        :aria-pressed="tab.props.name === model"
        @click="changeTab(tab.props.name)"
      >
        {{ tab.props.label }}
      </button>
    </template>
  </div>
  <template v-for="afrTabPlane in slotsDefault" :key="afrTabPlane.props.name">
    <component
      :is="afrTabPlane"
      v-if="model === afrTabPlane.props.name || afrTabPlane.props['keep-mounted']"
      v-show="model === afrTabPlane.props.name"
    />
  </template>
  <div v-if="position === 'bottom'" class="afr-tabs-footer" role="group" aria-label="Разделы">
    <template v-for="tab in slotsDefault" :key="tab.props.name">
      <button
        type="button" class="afr-tabs-header-btn"
        :class="{ 'is-active-tab': tab.props.name === model }"
        :aria-pressed="tab.props.name === model"
        @click="changeTab(tab.props.name)"
      >
        {{ tab.props.label }}
      </button>
    </template>
  </div>
</div>
</template>

<style scoped>
.afr-tabs{
  @apply h-full;
}

.afr-tabs-header{
  @apply flex rounded-t overflow-hidden;
}

.afr-tabs-header-btn{
  @apply cursor-pointer flex-1 text-center bg-blue-100 py-2 hover:bg-blue-200 text-sky-700 transition duration-300;
}

.afr-tabs-header-btn { min-height:44px; min-width:0; overflow-wrap:anywhere; }
.afr-tabs-header-btn:focus-visible { outline:3px solid #195bb2; outline-offset:-3px; }

.afr-tabs-header-btn:not(:last-child){
  @apply  border-r border-r-blue-100;
}

.is-active-tab{
  @apply bg-blue-200;
}

.afr-tabs--bottom { display:flex; flex-direction:column; }
.afr-tabs--bottom :deep(.afr-tab-plane) { flex:1; min-height:0; height:auto; }

.afr-tabs-footer{
  @apply mx-4 mb-3 mt-2 flex shrink-0 gap-1 rounded-xl bg-slate-100 p-1;
}
.afr-tabs-footer .afr-tabs-header-btn {
  @apply rounded-lg border-0 bg-transparent px-1 text-sm font-medium leading-tight text-slate-600 hover:bg-white/70;
}
.afr-tabs-footer .is-active-tab {
  @apply bg-white font-semibold text-sky-900 shadow-sm ring-1 ring-inset ring-sky-200;
}
@media (prefers-reduced-motion: reduce) {
  .afr-tabs-header-btn { transition: none; }
}
</style>
