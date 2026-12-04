<script setup>
import AfrWordExerciseDialog from '@/App/Components/Dialog/AfrWordExerciseDialog.vue';
import { listeningWidget } from '@/App/Store/widgetsMenu.js';
</script>

<template>
  <afr-word-exercise-dialog :title="listeningWidget.title" :exercise="listeningWidget.exercise" />
</template>
