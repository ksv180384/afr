<script setup>
import AfrWordExerciseDialog from './Dialog/AfrWordExerciseDialog.vue';
import { writingWidget } from '@/App/Store/widgetsMenu.js';
</script>

<template>
  <afr-word-exercise-dialog :title="writingWidget.title" :exercise="writingWidget.exercise" />
</template>
