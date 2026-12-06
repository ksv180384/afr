<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Icon } from '@iconify/vue';

import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import AfrAvatar from '@/App/Components/AfrAvatar.vue';
import AfrGender from '@/App/Components/AfrGender.vue';
import DailyPracticeIcon from '@/App/Components/Learning/DailyPracticeIcon.vue';
import AfrMenuFullPage from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPage.vue';
import AfrMenuFullPageItem from '@/App/Components/Menu/MenuFullPage/AfrMenuFullPageItem.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';

const props = defineProps({
  authUser: { type: Object, default: null },
  words: { type: Array, default: () => [] },
  proverb: { type: Object, default: null },
  user: { type: Object, required: true },
});

const page = usePage();
const canOpenDirectory = computed(() => Boolean(page.props.auth?.user?.email_verified_at));
const channels = [
  { field: 'email', label: 'Электронная почта', prefix: 'mailto:' },
  { field: 'ok', label: 'Одноклассники', prefix: 'https://ok.ru/', icon: 'fa-brands:odnoklassniki-square' },
  { field: 'vk', label: 'ВКонтакте', prefix: 'https://vk.com/', icon: 'ri:vk-fill' },
  { field: 'youtube', label: 'YouTube', prefix: 'https://youtube.com/', icon: 'mdi:youtube' },
  { field: 'telegram', label: 'Telegram', prefix: 'https://t.me/', icon: 'ic:baseline-telegram' },
];
const contacts = computed(() => channels.filter(({ field }) => props.user[field]?.trim()));
</script>

<template>
  <DefaultLayout :auth-user="authUser" :words="words" :proverb="proverb">
    <SeoHead
      :title="`Пользователь ${user.name}`"
      :description="`Пользователь ${user.name}`"
      :no-index="true"
    />

    <main class="profile-page">
      <article class="profile-card" aria-labelledby="profile-name">
        <header>
          <div class="profile-cover">
            <Link :href="route(canOpenDirectory ? 'users' : 'index')" class="cover-link">
              <DailyPracticeIcon name="chevron" class="rotate-180" />
              {{ canOpenDirectory ? 'Все участники' : 'На главную' }}
            </Link>
            <Link v-if="canOpenDirectory && authUser?.id === user.id" :href="route('profile.edit')" class="cover-link">
              <DailyPracticeIcon name="pencil" />
              Редактировать
            </Link>
          </div>

          <div class="profile-summary">
            <AfrAvatar
              :src="user.has_avatar ? user.avatar_link : null"
              :name="user.name"
              :color-key="user.id"
              loading="eager"
              class="profile-avatar"
              aria-hidden="true"
            />
            <div class="identity">
              <div class="name-row">
                <h1 id="profile-name">{{ user.name }}</h1>
                <AfrGender v-if="user.gender" :gender="user.gender" :size="20" />
              </div>
              <span v-if="user.rang?.title" class="rank">{{ user.rang.title }}</span>
            </div>
            <p v-if="user.created_at" class="registration">
              <DailyPracticeIcon name="calendar" />
              На сайте с {{ user.created_at }}
            </p>
          </div>
        </header>

        <section v-if="user.info?.trim()" class="profile-section" aria-labelledby="profile-about">
          <h2 id="profile-about">О себе</h2>
          <p class="bio">{{ user.info }}</p>
        </section>

        <section v-if="contacts.length" class="profile-section" aria-labelledby="profile-contacts">
          <h2 id="profile-contacts">Контакты</h2>
          <AfrMenuFullPage variant="catalog" class="contacts">
            <AfrMenuFullPageItem
              v-for="channel in contacts"
              :key="channel.field"
              :href="channel.prefix + user[channel.field].trim()"
              :target="['email', 'telegram'].includes(channel.field) ? null : '_blank'"
              external
            >
              <span class="contact-icon" aria-hidden="true">
                <Icon v-if="channel.icon" :icon="channel.icon" width="22" height="22" />
                <DailyPracticeIcon v-else name="mail" />
              </span>
              <span class="contact-text">
                <span class="contact-label">{{ channel.label }}</span>
                <span>{{ user[channel.field] }}</span>
              </span>
            </AfrMenuFullPageItem>
          </AfrMenuFullPage>
        </section>
      </article>
    </main>
  </DefaultLayout>
</template>

<style scoped>
.profile-page {
  @apply min-w-0 flex-1 bg-sky-50 px-3 py-4 sm:px-6 sm:py-6;
}

.profile-card {
  @apply mx-auto max-w-5xl overflow-hidden rounded-2xl border border-sky-100 bg-white text-sky-950 shadow-sm;
  overflow-wrap: anywhere;
}

.profile-cover {
  @apply flex min-h-28 flex-wrap items-start justify-between gap-2 bg-sky-900 px-4 py-3 sm:min-h-40 sm:px-7 sm:py-5;
  background-image: linear-gradient(95deg, #123f62ef, #175b8673 52%, transparent),
    url('../../Components/Learning/assets/daily-practice-paris.webp');
  background-size: cover;
  background-position: center 49%;
}

.cover-link {
  @apply inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-sky-950/80 px-3 text-sm font-semibold text-white hover:bg-sky-950 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white;
}

.cover-link :deep(svg) {
  @apply size-4;
}

.profile-summary {
  @apply grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-3 px-4 pb-5 sm:gap-x-5 sm:px-7 sm:pb-6;
}

.profile-avatar {
  @apply relative -mt-7 size-20 self-start text-2xl ring-4 ring-white sm:-mt-10 sm:size-32 sm:text-4xl;
}

.profile-avatar :deep(img) {
  @apply object-top;
}

.identity {
  @apply min-w-0 pt-3 sm:pt-4;
}

.name-row {
  @apply flex items-center gap-2;
}

.name-row h1 {
  @apply min-w-0 text-2xl font-bold leading-tight tracking-tight sm:text-3xl;
}

.rank {
  @apply mt-1.5 inline-block rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-800;
}

.registration {
  @apply col-span-full flex items-center gap-2 text-sm text-slate-600;
}

.registration :deep(svg) {
  @apply size-4 text-sky-700;
}

.profile-section {
  @apply border-t border-sky-100 px-4 py-5 sm:px-7 sm:py-6;
}

.profile-section h2 {
  @apply mb-3 text-lg font-bold;
}

.bio {
  @apply max-w-prose whitespace-pre-line text-[15px] leading-7 text-slate-700;
}

.contacts {
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr));
}

.contacts :deep(a) {
  @apply justify-start gap-3 px-3 py-2.5;
}

.contacts :deep(a::after) {
  @apply ml-auto;
}

.contact-icon {
  @apply grid size-10 shrink-0 place-items-center rounded-lg bg-sky-50 text-sky-700;
}

.contact-text {
  @apply flex min-w-0 flex-col gap-0.5 text-sm;
}

.contact-label {
  @apply text-xs font-medium text-slate-600;
}

@media (min-width: 768px) {
  .profile-summary {
    @apply grid-cols-[auto_minmax(0,1fr)_auto];
  }

  .registration {
    @apply col-auto pt-4;
  }
}
</style>
