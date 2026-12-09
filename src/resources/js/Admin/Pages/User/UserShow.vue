<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Lock, Message } from '@element-plus/icons-vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import api from '@/Admin/Services/Api';
import UserPage from './Components/UserPage.vue';
import AccountStatus from './Components/AccountStatus.vue';

const props = defineProps({ authUser: Object, user: Object });
const user = ref(props.user);
watch(() => props.user, value => { user.value = value; });
const dialog = ref(false);
const action = ref('access');
const busy = ref(false);
const error = ref('');
const notice = ref('');
const self = computed(() => props.authUser?.id === user.value.id);
const accessLabel = computed(() => user.value.is_ban ? 'Разблокировать' : 'Заблокировать');
const emailLabel = computed(() => user.value.email_verified_at ? 'Снять подтверждение' : 'Подтвердить email');
const actionLabel = computed(() => action.value === 'access' ? accessLabel.value : emailLabel.value);
const consequence = computed(() => {
  if (action.value === 'email') return user.value.email_verified_at
    ? 'Для доступа к разделам с проверкой email пользователю понадобится снова подтвердить адрес.'
    : 'Адрес будет отмечен как подтверждённый.';
  return user.value.is_ban ? 'Пользователь сможет снова войти в аккаунт.' : 'Текущие сеансы пользователя будут завершены. Вход будет доступен после разблокировки.';
});
const channels = { facebook: 'Facebook', twitter: 'Twitter', vk: 'VK', odnoklassniki: 'Одноклассники', telegram: 'Telegram', viber: 'Viber', instagram: 'Instagram', youtube: 'YouTube' };
const contacts = computed(() => Object.entries(channels).map(([key, label]) => [label, user.value.infos?.[key]]).filter(([, value]) => value));
const visibility = computed(() => Object.entries({ email: 'Email', ...channels, info: 'О себе', sex: 'Пол' }).map(([key, label]) => [label, user.value.config?.[key]?.title]));
const profile = computed(() => [
  ['Дата регистрации', user.value.created_at], ['Последнее изменение', user.value.updated_at],
  ['Пол', user.value.gender?.title], ['Ранг', user.value.rang?.title],
  ['О себе', user.value.info], ['Подпись', user.value.signature],
]);

function confirmAction(type) {
  action.value = type;
  error.value = '';
  notice.value = '';
  dialog.value = true;
}

async function save() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    const { id, is_ban, email_verified_at } = user.value;
    const result = action.value === 'access'
      ? await api.user.ban({ id, ban: !is_ban })
      : await api.user.toggleEmailVerification({ id, verified: !email_verified_at });
    user.value = result.user;
    notice.value = action.value === 'access'
      ? (result.user.is_ban ? 'Аккаунт заблокирован.' : 'Аккаунт разблокирован.')
      : (result.user.email_verified_at ? 'Email подтверждён.' : 'Подтверждение email снято.');
    dialog.value = false;
  } catch (e) {
    error.value = e.response?.data?.message || 'Не удалось сохранить изменение. Попробуйте ещё раз.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <UserPage :auth-user="authUser" title="Карточка пользователя" :heading="user.name">
    <template #portrait><img class="portrait" :src="user.avatar_link" width="64" height="64" alt="" /></template>
    <template #context><p>ID {{ user.id }} · {{ user.email || 'Email не указан' }}</p></template>
    <template #summary><Link class="banner-link back-link" :href="route('admin.users')"><el-icon><ArrowLeft /></el-icon> К списку</Link></template>

    <div class="manage-grid">
      <section class="section-card manage-card">
        <h2><el-icon><Lock /></el-icon> Доступ к аккаунту</h2>
        <div><AccountStatus :blocked="user.is_ban" /></div>
        <p v-if="self">Это ваш аккаунт.</p>
        <el-button v-else :type="user.is_ban ? 'primary' : 'danger'" plain :disabled="busy" @click="confirmAction('access')">{{ accessLabel }}</el-button>
      </section>
      <section class="section-card manage-card">
        <h2><el-icon><Message /></el-icon> Электронная почта</h2>
        <p>{{ user.email_verified_at ? 'Подтверждена · ' + user.email_verified_at : 'Не подтверждена' }}</p>
        <p v-if="user.send_verified_email_at" class="secondary">Письмо отправлено {{ user.send_verified_email_at }}</p>
        <el-button :disabled="busy || !user.email" plain @click="confirmAction('email')">{{ emailLabel }}</el-button>
      </section>
    </div>
    <p v-if="notice" role="status" class="feedback">{{ notice }}</p>
    <p v-if="error && !dialog" role="alert" class="failure">{{ error }}</p>

    <section class="section-card">
      <h2>Профиль</h2>
      <dl class="field-grid"><div v-for="[label, value] in profile" :key="label"><dt>{{ label }}</dt><dd>{{ value || '—' }}</dd></div></dl>
    </section>
    <details class="section-card"><summary>Контакты</summary>
      <dl v-if="contacts.length" class="field-grid"><div v-for="[label, value] in contacts" :key="label"><dt>{{ label }}</dt><dd>{{ value }}</dd></div></dl>
      <p v-else class="secondary detail-empty">Контакты не указаны.</p>
    </details>
    <details class="section-card"><summary>Настройки видимости</summary>
      <dl class="field-grid"><div v-for="[label, value] in visibility" :key="label"><dt>{{ label }}</dt><dd>{{ value || '—' }}</dd></div></dl>
    </details>
    <details class="section-card"><summary>Служебные данные</summary>
      <dl class="field-grid">
        <div><dt>Код ранга</dt><dd>{{ user.rang?.alias || '—' }}</dd></div>
        <div><dt>Флаг admin</dt><dd>{{ user.admin ? 'Да' : 'Нет' }}</dd></div>
        <div><dt>Права администратора</dt><dd>{{ user.is_admin ? 'Да' : 'Нет' }}</dd></div>
        <div><dt>Права модератора</dt><dd>{{ user.is_moderator ? 'Да' : 'Нет' }}</dd></div>
        <div><dt>Файл аватара</dt><dd>{{ user.avatar || '—' }}</dd></div>
        <div><dt>Токен подтверждения</dt><dd>{{ user.has_confirm_token ? 'Выдан' : 'Отсутствует' }}</dd></div>
      </dl>
    </details>

    <AfrDialog v-model="dialog" width="28rem">
      <template #header>{{ actionLabel }}?</template>
      <strong>{{ user.name }}</strong>
      <p class="consequence">{{ consequence }}</p>
      <p v-if="error" role="alert" class="failure">{{ error }}</p>
      <template #footer><div class="dialog-actions">
        <el-button @click="dialog = false">Отмена</el-button>
        <el-button :type="action === 'access' && !user.is_ban ? 'danger' : 'primary'" :loading="busy" @click="save">{{ actionLabel }}</el-button>
      </div></template>
    </AfrDialog>
  </UserPage>
</template>

<style scoped>
.portrait { width: clamp(48px, 8cqw, 68px); aspect-ratio: 1; height: auto; object-fit: cover; border-radius: .9rem; border: 2px solid #ffffff80; background: white; }
.back-link, h2 { display: inline-flex; align-items: center; gap: .55rem; }
.manage-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .85rem; }
.manage-card { display: flex; flex-direction: column; align-items: flex-start; gap: .65rem; }
.manage-card .el-button { margin-top: auto; min-height: 36px; }
h2, summary { color: var(--practice-ink); font-size: 1.05rem; font-weight: 650; }
h2 .el-icon { color: var(--practice-blue); }
summary { cursor: pointer; }
.secondary, dt { color: var(--practice-muted); font-size: .84rem; }
.field-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 1.5rem; margin-top: .75rem; }
.field-grid div { padding: .65rem 0; border-top: 1px solid var(--practice-border); }
dd { margin: .15rem 0 0; white-space: pre-line; }
.feedback, .failure { margin: 0 0 .85rem; padding: .7rem .9rem; border-radius: .6rem; }
.feedback { background: #e8f4ec; color: #236043; }
.failure { background: #fdecec; color: #9c3336; }
.consequence, .detail-empty { margin: .5rem 0; }
.dialog-actions { display: flex; justify-content: flex-end; gap: .5rem; flex-wrap: wrap; }
@container (max-width: 520px) {
  .manage-grid { grid-template-columns: 1fr; gap: 0; }
  .field-grid { grid-template-columns: 1fr; }
  .manage-card .el-button { min-height: 44px; }
}
</style>
