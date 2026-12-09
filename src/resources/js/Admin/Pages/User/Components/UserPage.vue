<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';

defineProps({ authUser: Object, title: String, heading: String, fixedHeight: Boolean });
</script>

<template>
  <AdminLayout :auth-user="authUser" :title="title" :fixed-height="fixedHeight">
    <Head :title="title"><meta name="robots" content="noindex, nofollow" /></Head>
    <main class="daily-admin practice-admin user-page" :class="{ 'user-page--fixed': fixedHeight }">
      <header class="section-banner">
        <div class="identity">
          <slot name="portrait" />
          <div class="section-intro"><h1>{{ heading || title }}</h1><slot name="context" /></div>
        </div>
        <div class="section-summary"><slot name="summary" /></div>
      </header>
      <slot />
    </main>
  </AdminLayout>
</template>

<style src="../../../../../css/practice-admin.css"></style>
<style scoped>
.user-page { padding: clamp(.65rem, 2vw, 1.25rem); min-height: calc(100vh - 56px); overflow-wrap: anywhere; }
.identity { display: flex; align-items: center; gap: .9rem; min-width: 0; }
.identity > div { min-width: 0; }
.user-page .section-banner { margin-top: 0; }
.user-page--fixed { display: flex; flex: 1; flex-direction: column; min-height: 0; }
</style>
