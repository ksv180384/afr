<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { prepareGuestAuthentication } from '@/App/Learning/guestSyncState.js';
import { isMenuItemActive } from '@/App/Store/menu.js';
import AfrMenuFullPage from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPage.vue';
import AfrMenuFullPageItem from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPageItem.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrSidebarAvatar from './AfrSidebarAvatar.vue';

defineProps({
  user: { type: Object, default: null },
  menu: { type: Array, required: true },
});

const page = usePage();
const error = ref('');
const authenticate = async (path) => {
  error.value = '';
  try { router.visit(path + (await prepareGuestAuthentication() ? '?practice=1' : '')); }
  catch (failure) { error.value = failure.message; }
};
</script>

<template>
  <nav class="site-links" aria-label="Разделы сайта">
    <afr-menu-full-page variant="contents">
      <afr-menu-full-page-item v-for="item in menu" :key="item.name"
        :href="route(item.name)" :is-active="isMenuItemActive(page.url, item)">
        <daily-practice-icon :name="item.icon" />
        {{ item.title }}
      </afr-menu-full-page-item>
    </afr-menu-full-page>
  </nav>

  <div class="account">
    <Link v-if="user" class="profile-link" :href="route('profile.edit')">
      <afr-sidebar-avatar :avatar="user.avatar_link" />
      <span class="min-w-0"><span class="block font-semibold">{{ user.name }}</span><span class="text-sm text-slate-600">Профиль</span></span>
      <daily-practice-icon name="chevron" class="ml-auto" />
    </Link>
    <div v-else class="guest-links">
      <a :href="route('login')" @click.prevent="authenticate('/login')">Вход</a>
      <a :href="route('register')" @click.prevent="authenticate('/register')">Регистрация</a>
    </div>
    <p v-if="error" class="mt-2 text-sm text-red-700" role="alert">{{ error }}</p>
  </div>
</template>

<style scoped>
.site-links :deep(a) { @apply min-h-12 gap-3 text-base; }
.site-links :deep(svg) { @apply text-sky-700; }
.account { @apply mt-4 border-t border-slate-200 pt-4; overflow-wrap: anywhere; }
.profile-link { @apply flex items-center gap-3 rounded-xl bg-sky-50 p-3 text-sky-950; }
.guest-links { @apply grid grid-cols-2 gap-2; }
.guest-links a {
  @apply flex min-h-11 items-center justify-center rounded-lg border border-sky-200 px-2 py-2 text-sm font-semibold text-sky-900 hover:bg-sky-50;
}
.guest-links a:first-child { @apply border-sky-800 bg-sky-800 text-white hover:bg-sky-900; }
.account a:focus-visible { @apply outline outline-2 outline-offset-2 outline-sky-700; }
</style>
