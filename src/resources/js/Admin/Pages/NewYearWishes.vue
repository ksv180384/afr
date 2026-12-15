<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Delete, EditPen, Plus, Search } from '@element-plus/icons-vue';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';

const props = defineProps({ authUser: Object, wishes: Array, notice: String });
const search = ref('');
const filtered = computed(() => {
  const query = search.value.trim().toLowerCase();
  return (props.wishes ?? []).filter(({ text, translation }) =>
    text.toLowerCase().includes(query) || translation.toLowerCase().includes(query));
});

const form = useForm({ text: '', translation: '' });
const visible = ref(false);
const selected = ref(null);
const deleting = ref(false);
const french = ref(null);

function open(wish = null, remove = false) {
  selected.value = wish;
  deleting.value = remove;
  form.clearErrors();
  form.text = wish?.text ?? '';
  form.translation = wish?.translation ?? '';
  visible.value = true;
}

function submit() {
  if (form.processing) return;
  const id = selected.value?.id;
  const options = {
    preserveScroll: !!id,
    onSuccess() {
      visible.value = false;
      if (!id) search.value = '';
    },
    onError() { visible.value = true; },
  };
  if (deleting.value) {
    form.delete(route('admin.new-year-wishes.destroy', id), options);
  } else if (id) {
    form.put(route('admin.new-year-wishes.update', id), options);
  } else {
    form.post(route('admin.new-year-wishes.store'), options);
  }
}
</script>

<template>
  <Head title="Новогодние пожелания" />
  <AdminLayout :auth-user="authUser" title="Новогодние пожелания">
    <main class="wishes">
      <header>
        <div>
          <h1>Новогодние пожелания</h1>
          <p>В <Link :href="route('admin.themes.index')">предновогодней и новогодней темах</Link> вместо пословицы показывается случайное пожелание с переводом.</p>
        </div>
        <el-button type="primary" :icon="Plus" :disabled="!wishes || form.processing" @click="open()">Добавить пожелание</el-button>
      </header>

      <el-alert v-if="!wishes" title="Не удалось прочитать список пожеланий. Проверьте файл new-year-wishes.json." type="error" :closable="false" />
      <el-alert v-else-if="notice && !visible && !form.processing" :title="notice" type="success" :closable="false" />

      <section v-if="wishes" class="catalog" aria-label="Список пожеланий">
        <div class="toolbar">
          <el-input v-model="search" :prefix-icon="Search" clearable aria-label="Поиск по пожеланию или переводу"
            placeholder="Поиск по пожеланию или переводу" />
          <span role="status">{{ search.trim() ? 'Найдено ' + filtered.length + ' из ' : 'Всего ' }}{{ wishes.length }}</span>
        </div>
        <article v-for="wish in filtered" :key="wish.id">
          <div class="pair">
            <h2 lang="fr">{{ wish.text }}</h2>
            <p lang="ru">{{ wish.translation }}</p>
          </div>
          <div class="actions">
            <el-button link type="primary" :icon="EditPen" :disabled="form.processing"
              :aria-label="'Изменить «' + wish.text + '»'" @click="open(wish)">Изменить</el-button>
            <el-button link type="danger" :icon="Delete" :disabled="form.processing"
              :aria-label="'Удалить «' + wish.text + '»'" @click="open(wish, true)">Удалить</el-button>
          </div>
        </article>
        <p v-if="!wishes.length" class="empty">Список пуст. Добавьте пожелание, чтобы карточка появилась в обеих праздничных темах.</p>
        <p v-else-if="!filtered.length" class="empty">Ничего не найдено. Попробуйте другое слово.</p>
      </section>
    </main>

    <AfrDialog v-model="visible" width="34rem" scroll-body @opened="french?.focus()">
      <template #header>
        {{ deleting ? 'Удалить пожелание?' : selected ? 'Изменить пожелание' : 'Новое пожелание' }}
      </template>
      <form id="wish-form" @submit.prevent="submit">
        <template v-if="deleting">
          <div class="pair">
            <h2 lang="fr">{{ selected.text }}</h2>
            <p lang="ru">{{ selected.translation }}</p>
          </div>
          <p v-if="wishes.length === 1">Это последнее пожелание. Карточка на сайте скроется, пока вы не добавите новое.</p>
          <p v-else>Пожелание и перевод будут удалены без возможности восстановления.</p>
        </template>
        <template v-else>
          <div>
            <label for="wish-text">Пожелание на французском</label>
            <el-input id="wish-text" ref="french" v-model="form.text" lang="fr" type="textarea" :rows="3"
              required maxlength="300" show-word-limit :disabled="form.processing" />
            <p v-if="form.errors.text" class="error" role="alert">{{ form.errors.text }}</p>
          </div>
          <div>
            <label for="wish-translation">Перевод на русский</label>
            <el-input id="wish-translation" v-model="form.translation" lang="ru" type="textarea" :rows="3"
              required maxlength="300" show-word-limit :disabled="form.processing" />
            <p v-if="form.errors.translation" class="error" role="alert">{{ form.errors.translation }}</p>
          </div>
        </template>
        <p v-if="form.errors.wish" class="error" role="alert">{{ form.errors.wish }}</p>
      </form>
      <template #footer>
        <div class="actions">
          <el-button :disabled="form.processing" @click="visible = false">Отмена</el-button>
          <el-button form="wish-form" native-type="submit" :type="deleting ? 'danger' : 'primary'"
            :loading="form.processing" :disabled="!deleting && (!form.text.trim() || !form.translation.trim())">
            {{ deleting ? 'Да, удалить' : 'Сохранить' }}
          </el-button>
        </div>
      </template>
    </AfrDialog>
  </AdminLayout>
</template>

<style scoped>
.wishes { display: grid; gap: 1.1rem; padding: clamp(.85rem, 2.5vw, 2rem); color: #18344c; }
header, .toolbar, article, .actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
header > div { flex: 1 1 28rem; }
h1 { font-size: 1.6rem; font-weight: 720; letter-spacing: -.025em; }
h2 { color: #18344c; font-size: 1rem; font-weight: 650; }
p, .toolbar { color: #526882; font-size: .88rem; }
a { color: #165ca7; text-decoration: underline; text-underline-offset: .15em; }
.catalog { min-width: 0; border: 1px solid #dce6f1; border-radius: .85rem; background: white; }
.toolbar, article, .empty { padding: .9rem 1.1rem; }
.toolbar .el-input { max-width: 25rem; }
article, .empty { border-top: 1px solid #e4ecf5; }
.pair { flex: 1 1 25rem; min-width: 0; overflow-wrap: anywhere; text-wrap: pretty; }
.pair p { margin-top: .2rem; }
.actions { justify-content: flex-end; }
.actions .el-button { margin: 0; min-height: 36px; }
.el-button--primary { --el-button-bg-color: #1863b2; --el-button-border-color: #1863b2; --el-button-hover-bg-color: #104d91; }
.el-button--danger { --el-button-bg-color: #b02c37; --el-button-border-color: #b02c37; --el-button-hover-bg-color: #8f1924; }
.actions .el-button.is-link:not(.is-disabled) { color: var(--el-button-border-color); }
.actions .el-button.is-link:hover { text-decoration: underline; }
form { display: grid; gap: 1rem; font-size: .9rem; }
label { display: block; margin-bottom: .35rem; font-weight: 600; }
.error { color: #ae221e; }
@media (max-width: 750px) {
  h1 { font-size: 1.35rem; }
  article { gap: .3rem; padding-bottom: .45rem; }
  .el-button { min-height: 44px; }
  form :deep(textarea) { font-size: 1rem; }
}
</style>
