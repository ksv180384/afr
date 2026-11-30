<script setup>
import { Icon } from '@iconify/vue';

import DefaultLayout from '@/App/Layouts/DefaultLayout.vue';
import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrGender from '@/App/Components/AfrGender.vue';

defineProps({
  authUser: { type: Object, default: null },
  words: { type: Array, default: [] },
  proverb: { type: Object, default: {} },
  user: { type: Object, default: {} },
});
</script>

<template>
  <default-layout
    :auth-user="authUser"
    :words="words"
    :proverb="proverb"
  >
    <seo-head
      :title="`Пользователь ${user.name}`"
      :description="`Пользователь ${user.name}`"
      :no-index="true"
    />

    <div class="user-wrapper">

      <div class="flex flex-col lg:flex-row gap-2 lg:gap-4">
        <div class="flex flex-col items-center">
          <div class="img-block">
            <img :src="user.avatar_link" :alt="user.name" loading="lazy">
          </div>
        </div>
        <div class="flex flex-col gap-1 flex-1">
          <div class="flex items-center gap-2 justify-center lg:justify-start">
            <span class="font-bold text-2xl">{{ user.name }}</span> <afr-gender v-if="user.gender" :gender="user.gender"/>
          </div>
          <div class="text-sm mb-2 -mt-1.5 flex justify-center lg:justify-start">
            {{ user.rang.title }}
          </div>
          <div v-if="user.email">
            Email: <span class="font-bold">{{ user.email }}</span>
          </div>
          <div v-if="user.ok || user.vk || user.youtube || user.telegram" class="contacts-links">
            <a v-if="user.ok" :href="`https://ok.ru/${user.ok}`" target="_blank" rel="nofollow noopener">
              <Icon icon="fa-brands:odnoklassniki-square" width="28px" height="28px" color="#ee8308"/>
            </a>
            <a v-if="user.vk" :href="`https://vk.com/${user.vk}`" target="_blank" rel="nofollow noopener">
              <Icon icon="ri:vk-fill" width="28px" height="28px" color="#5181b8"/>
            </a>
            <a v-if="user.youtube" :href="`https://youtube.com/${user.youtube}`" target="_blank" rel="nofollow noopener">
              <Icon icon="mdi:youtube" width="28px" height="28px" color="red"/>
            </a>
            <a v-if="user.telegram" :href="`https://t.me/${user.telegram}`">
              <Icon icon="ic:baseline-telegram" width="28px" height="28px" color="#039be5"/>
            </a>
          </div>
          <div v-if="user.info" class="my-4">
            {{ user.info }}
          </div>
          <div>
            Дата регистрации: <span class="font-bold">{{ user.created_at }}</span>
          </div>
        </div>
      </div>
    </div>
  </default-layout>
</template>

<style scoped>
.user-wrapper{
  @apply bg-sky-50 min-h-full px-2 py-4 lg:p-10;
}

.img-block{
  @apply h-[240px] w-[180px] rounded-lg overflow-hidden;
}

.img-block img{
  @apply w-full h-full object-cover object-top;
}

.contacts-links{
  @apply flex gap-2 mt-4;
}
</style>
