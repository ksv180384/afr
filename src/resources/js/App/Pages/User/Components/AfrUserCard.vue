<script setup>
import { Link } from '@inertiajs/vue3';
import AfrAvatar from '@/App/Components/AfrAvatar.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';

defineProps({
  user: { type: Object, required: true },
});

</script>

<template>
  <Link :href="route('user.show', { id: user.id })" class="user-card">
    <AfrAvatar
      :src="user.has_avatar ? user.avatar_link : null"
      :name="user.name"
      :color-key="user.id"
      class="user-avatar"
      aria-hidden="true"
    />
    <span class="user-info">
      <strong>{{ user.name }}</strong>
      <span v-if="user.rang?.title" class="user-rank">{{ user.rang.title }}</span>
    </span>
    <DailyPracticeIcon name="chevron" class="profile-arrow" />
  </Link>
</template>

<style scoped>
.user-card {
  @apply flex h-full min-w-0 items-center gap-3 rounded-xl border border-sky-100 bg-white px-3.5 py-3 text-sky-950 shadow-sm motion-safe:transition sm:px-4 sm:py-4;
}

.user-card:hover, .user-card:focus-visible {
  @apply border-sky-300 shadow-md;
}

.user-card:focus-visible {
  @apply outline outline-2 outline-offset-2 outline-sky-700;
}

.user-avatar {
  @apply h-12 w-12 text-lg sm:h-14 sm:w-14;
}

.user-info {
  @apply flex min-w-0 flex-1 flex-col items-start gap-1 text-[15px] leading-snug;
  overflow-wrap: anywhere;
}

.user-rank {
  @apply text-xs leading-normal text-slate-600;
}

.user-card .profile-arrow {
  @apply h-4 w-4 text-slate-400 motion-safe:transition;
}

.user-card:hover .profile-arrow, .user-card:focus-visible .profile-arrow {
  @apply text-sky-700 motion-safe:translate-x-0.5;
}
</style>
