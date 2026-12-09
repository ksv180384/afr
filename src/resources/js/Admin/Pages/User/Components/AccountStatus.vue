<script setup>
import { CircleCheck, Lock } from '@element-plus/icons-vue';
defineProps({ blocked: Boolean });
</script>
<template>
  <span class="account-status" :class="{ blocked }">
    <el-icon aria-hidden="true"><component :is="blocked ? Lock : CircleCheck" /></el-icon>
    {{ blocked ? 'Заблокирован' : 'Активен' }}
  </span>
</template>
<style scoped>
.account-status { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .55rem; border-radius: 2rem; background: #e8f4ec; color: #236043; font-size: .76rem; font-weight: 650; white-space: nowrap; }
.account-status.blocked { background: #fdecec; color: #9c3336; }
</style>
