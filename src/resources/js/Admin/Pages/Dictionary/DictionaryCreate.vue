<script setup>
import { Link } from '@inertiajs/vue3';
import Shell from '@/Admin/Pages/DailySession/Shell.vue';
import DictionaryForm from './Components/DictionaryForm.vue';

defineProps({ authUser: Object, partOfSpeeches: Array });
</script>

<template>
  <Shell :auth-user="authUser" title="Добавить слово" heading="Добавить слово" :show-practice-nav="false">
    <template #summary><Link class="banner-link" :href="route('admin.dictionary')">К списку слов</Link></template>
    <DictionaryForm :part-of-speeches="partOfSpeeches" />
  </Shell>
</template>



