<script setup>
import { ref } from 'vue';
import { MoreFilled } from '@element-plus/icons-vue';

defineProps({ label: String, disabled: Boolean });
const trigger = ref(null);
defineExpose({ focus: () => trigger.value?.ref?.focus({ preventScroll: true }) });
</script>

<template>
  <el-dropdown trigger="click" placement="bottom-end">
    <el-button ref="trigger" circle text :icon="MoreFilled" :disabled="disabled" :aria-label="label" :title="label" />
    <template #dropdown>
      <el-dropdown-menu>
        <slot />
      </el-dropdown-menu>
    </template>
  </el-dropdown>
</template>
