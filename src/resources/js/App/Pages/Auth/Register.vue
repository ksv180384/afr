<script setup>
import { ref, computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { useVuelidate } from '@vuelidate/core';
import { required, email, sameAs, helpers } from '@vuelidate/validators';

import SeoHead from '@/App/Components/Seo/SeoHead.vue';
import AfrAuthLayout from '@/App/Layouts/AfrAuthLayout.vue';
import AfrInputLabel from '@/App/Components/Form/AfrInputLabel.vue';
import AfrLegalAgreements from '@/App/Components/Form/AfrLegalAgreements.vue';
import AfrButton from '@/App/Components/Form/AfrButton.vue';
import AfrInputErrorMessage from '@/App/Components/Form/AfrInputErrorMessage.vue';
import AfrNotification from '@/App/Components/Notification/AfrNotification.vue';
import AfrAuthCard from '@/App/Components/Card/AfrAuthCard.vue';

const form = useForm({
  email: '',
  name: '',
  password: '',
  password_confirmation: '',
  confirmation_rules: false,
  personal_data_consent: false,
  legal_version: usePage().props.legalVersion,
});
const rules = computed(() => {
  return {
    email: {
      required: helpers.withMessage('Заполните поле Email', required),
      email: helpers.withMessage('Неверный Email', email),
    },
    name: { required: helpers.withMessage('Заполните поле Имя', required) },
    password: {
      required: helpers.withMessage('Заполните поле Пароль', required),
      sameAsPassword: helpers.withMessage('Неверно подтвержден пароль.', sameAs(form.password_confirmation))
    },
    password_confirmation: {
      required: helpers.withMessage('Подтвердите пароль.', required),
    },
  }
});

const errors = ref({});
const notification = ref('');
const isShowNotification = ref(false);

const v$ = useVuelidate(rules, form);

const changeForm = async (val, fieldName) => {
  Object.keys(errors.value).forEach(key => delete errors[key]);
  if(fieldName){
    await v$.value?.[fieldName].$validate();
  }
  for(const error of v$.value.$errors){
    if(error.$params.type === 'sameAs' && !form.password_confirmation){
      continue;
    }
    if(error.$message){
      errors.value[error.$property] = error.$message;
    }
  }
}

const submit = async (e) => {
  errors.value = {};
  const isValidForm = await v$.value.$validate();
  changeForm();
  if (!isValidForm) {
    return;
  }

  form.post(route('register'), {
    onFinish: () => {
      form.reset('password', 'password_confirmation');
    },
    onError: (resErrors) => {
      for (const errorKey in resErrors) {
        errors.value[errorKey] = resErrors[errorKey];
      }
    }
  });
}
defineProps({ pageSeo: { type: Object, required: true } });
</script>

<template>
  <afr-auth-layout class="registration-page">

    <SeoHead v-bind="pageSeo.head" />

    <afr-auth-card :title="pageSeo.h1" class="w-[400px] max-w-full">
      <form @submit.prevent="submit">
        <div>
          <div class="">
            <afr-input-label
              v-model="form.email"
              class="my-4"
              label="Email"
              @change="val => changeForm(val, 'email')"
            />
            <template v-if="v$.email.$dirty && errors['email']">
              <afr-input-error-message class="-mt-3">{{ errors['email'] }}</afr-input-error-message>
            </template>
          </div>
          <div class="">
            <afr-input-label
              v-model="form.name"
              class="my-4"
              label="Имя/Логин"
              @change="val => changeForm(val, 'name')"
            />
            <template v-if="v$.name.$dirty && errors['name']">
              <afr-input-error-message class="-mt-3">{{ errors['name'] }}</afr-input-error-message>
            </template>
          </div>
          <div class="">
            <afr-input-label
              v-model="form.password"
              class="my-4"
              label="Пароль"
              native-type="password"
              @change="val => changeForm(val, 'password')"
            />
            <template v-if="v$.password.$dirty && errors['password'] || v$.password_confirmation.$dirty && errors['password_confirmation']">
              <afr-input-error-message class="-mt-3">{{ errors['password'] || errors['password_confirmation'] }}</afr-input-error-message>
            </template>
          </div>
          <div class="">
            <afr-input-label
              v-model="form.password_confirmation"
              class="my-4"
              label="Подтвердите пароль"
              native-type="password"
              @change="val => changeForm(val, 'password')"
            />
          </div>
        </div>

        <AfrLegalAgreements
          v-model:rules="form.confirmation_rules"
          v-model:consent="form.personal_data_consent"
          :errors="form.errors"
          class="mt-5"
          @update:rules="form.clearErrors('confirmation_rules')"
          @update:consent="form.clearErrors('personal_data_consent')"
        />

        <afr-notification v-model="isShowNotification" :notification="notification"/>

        <div v-if="notification" class="text-center mt-4">
          <Link :href="route('index')" class="link-small">На главную</Link>
        </div>

        <div class="form-item mt-4 text-center">
          <afr-button
            class="w-full"
            type="primary"
            size="large"
            native-type="submit"
            :loading="form.processing"
            :disabled="!form.confirmation_rules || !form.personal_data_consent"
          >
            Зарегистрироваться
          </afr-button>
        </div>
      </form>
    </afr-auth-card>
  </afr-auth-layout>
</template>
