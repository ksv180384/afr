<script setup>
import { usePage } from '@inertiajs/vue3';
import MiniLayout from '@/App/Layouts/MiniLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import BookReader from '@/App/Components/Books/BookReader.vue';

defineProps({ pageSeo: Object, book: Object, chapter: Object, audioUrl: String, authUser: Object });
const page = usePage();
</script>
<template>
  <mini-layout :auth-user="authUser">
    <seo-head v-bind="pageSeo.head" />
    <book-reader :key="audioUrl" :book="book" :chapter="chapter" :audio-url="audioUrl"
      :user-id="authUser?.id" :resume="page.props.query?.resume === '1'" />
  </mini-layout>
</template>
