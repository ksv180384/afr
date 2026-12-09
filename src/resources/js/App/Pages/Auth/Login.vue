<script setup>
import { ref } from 'vue';

import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrAuthLayout from '@/App/Layouts/AfrAuthLayout.vue';
import AfrAuthCard from '@/App/Components/Card/AfrAuthCard.vue';
import AfrLoginForm from '@/App/Components/Form/AfrLoginForm.vue';
import AfrNotification from '@/App/Components/Notification/AfrNotification.vue';

const props = defineProps({
  pageSeo: { type: Object, required: true },
  canResetPassword: Boolean,
  status: String,
  accountNotice: String,
  registrationUrl: { type: String, required: true },
});

const isShowNotification = ref(!!props.status);
</script>

<template>
  <afr-auth-layout>
    <SeoHead v-bind="pageSeo.head" />

    <afr-auth-card :title="pageSeo.h1" class="w-[400px] max-w-full">
      <p v-if="accountNotice" role="alert" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">{{ accountNotice }}</p>
      <afr-notification
        v-model="isShowNotification"
        class="mb-4"
        :notification="status"
      />
      <afr-login-form
        :can-reset-password="canResetPassword"
        :registration-url="registrationUrl"
      />
    </afr-auth-card>
  </afr-auth-layout>
</template>
