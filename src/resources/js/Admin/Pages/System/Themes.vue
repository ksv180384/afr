<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@element-plus/icons-vue';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';
import ThemePreview from '@/Admin/Components/ThemePreview.vue';

defineProps({ authUser: Object, themes: Array, active: String, notice: String });

const colors = { header: 'Шапка и подвал', button: 'Кнопки', background: 'Фон' };
const initialPalette = { name: '', header: '#16564a', button: '#b54834', background: '#cde4dc' };
const form = useForm(initialPalette);
const action = useForm({ id: '' });
const busy = computed(() => form.processing || action.processing);
const editing = ref(false);
const editId = ref(null);
const removing = ref(null);
const nameInput = ref(null);

function edit(theme = null) {
  form.clearErrors();
  action.clearErrors();
  removing.value = null;
  editId.value = theme?.id ?? null;
  for (const key of Object.keys(initialPalette)) form[key] = (theme ?? initialPalette)[key];
  editing.value = true;
  nextTick(() => nameInput.value?.focus());
}

function save() {
  const options = { onSuccess: () => { editing.value = false; } };
  if (editId.value) form.put(route('admin.themes.update', editId.value), options);
  else form.post(route('admin.themes.store'), options);
}

function activate(id) {
  removing.value = null;
  action.id = id;
  action.put(route('admin.themes.activate'), { preserveScroll: true });
}

function remove(id) {
  action.id = id;
  action.delete(route('admin.themes.destroy', id), {
    preserveScroll: true,
    onSuccess: () => { removing.value = null; },
  });
}
</script>

<template>
  <Head title="Темы сайта" />
  <AdminLayout :auth-user="authUser" title="Темы сайта">
    <main class="themes">
      <header>
        <div>
          <h1>Темы сайта</h1>
          <p>Оформление меняется для всех посетителей. Чтобы убрать украшения, включите стандартную тему.</p>
        </div>
        <el-button v-if="!editing" type="primary" :icon="Plus" :disabled="busy" @click="edit()">Создать тему</el-button>
      </header>

      <el-alert v-if="action.hasErrors" :title="Object.values(action.errors)[0]" type="error" :closable="false" />
      <el-alert v-else-if="notice && !editing && !busy" :title="notice" type="success" :closable="false" />

      <form v-if="editing" class="panel editor" @submit.prevent="save">
        <div class="fields">
          <h2>{{ editId ? 'Изменить тему' : 'Новая тема' }}</h2>
          <label for="theme-name">Название</label>
          <el-input id="theme-name" ref="nameInput" v-model="form.name" maxlength="60" required
            placeholder="Например, «Весенний Париж»" :disabled="busy" />
          <div class="colors">
            <label v-for="(label, field) in colors" :key="field">
              <input v-model="form[field]" type="color" :disabled="busy" />
              <span>{{ label }}<small>{{ form[field] }}</small></span>
            </label>
          </div>
          <p v-if="editId === active">После сохранения новые цвета увидят все посетители.</p>
          <p v-else>Сначала сохраните тему, затем включите её в списке.</p>
          <p v-if="form.hasErrors" class="error" role="alert">{{ Object.values(form.errors)[0] }}</p>
          <div class="actions">
            <el-button native-type="submit" type="primary" :loading="form.processing" :disabled="!form.name.trim()">Сохранить</el-button>
            <el-button :disabled="busy" @click="editing = false">Отмена</el-button>
          </div>
        </div>
        <ThemePreview :theme="form" />
      </form>

      <div class="catalog">
        <article v-for="item in themes" :key="item.id" class="panel" :class="{ active: active === item.id }">
          <ThemePreview :theme="item" />
          <div class="title">
            <h2>{{ item.name }}</h2>
            <el-tag v-if="active === item.id" type="success">Включена</el-tag>
          </div>
          <p v-if="removing === item.id">Удалить эту тему?</p>
          <p v-else>{{ item.description ?? 'Своя цветовая тема' }}</p>
          <div v-if="removing === item.id" class="actions">
            <el-button type="danger" :loading="busy" @click="remove(item.id)">Да, удалить</el-button>
            <el-button :disabled="busy" @click="removing = null">Отмена</el-button>
          </div>
          <div v-else class="actions">
            <el-button v-if="active !== item.id" type="primary" plain :disabled="busy || editing"
              :aria-label="'Включить тему «' + item.name + '»'" @click="activate(item.id)">Включить</el-button>
            <a v-else href="/" target="_blank" rel="noopener">Открыть сайт ↗</a>
            <Link v-if="item.newYearWishes" :href="route('admin.new-year-wishes.index')">Пожелания</Link>
            <template v-if="item.custom">
              <el-button link type="primary" :disabled="busy || editing" @click="edit(item)">Изменить</el-button>
              <el-button v-if="active !== item.id" link type="danger" :disabled="busy || editing"
                @click="removing = item.id">Удалить</el-button>
            </template>
          </div>
        </article>
      </div>
    </main>
  </AdminLayout>
</template>

<style scoped>
.themes { display: grid; gap: 1.15rem; padding: clamp(.85rem, 2.5vw, 2rem); color: #18344c; }
header, .title, .actions, .colors { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
header, .title { justify-content: space-between; }
h1 { font-size: 1.6rem; font-weight: 720; letter-spacing: -.025em; }
h2 { font-size: 1.05rem; font-weight: 650; overflow-wrap: anywhere; }
p, small { color: #526882; font-size: .88rem; }
small { display: block; font-size: .75rem; }
.catalog { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: 1rem; }
.panel { display: flex; flex-direction: column; gap: .8rem; border: 1px solid #dce6f1; border-radius: .85rem; background: white; padding: 1rem; }
.active { border-color: #3a83c7; box-shadow: inset 0 0 0 1px #3a83c7; }
.editor { display: grid; align-items: center; grid-template-columns: minmax(0, 1fr) minmax(15rem, 33%); gap: 1.5rem; }
.fields { display: grid; gap: .65rem; min-width: 0; font-size: .875rem; }
.colors { gap: .8rem 1.5rem; }
.colors label { display: flex; gap: .5rem; align-items: center; cursor: pointer; }
input[type=color] { width: 44px; height: 44px; background: white; cursor: pointer; }
.actions { margin-top: auto; min-height: 36px; }
.actions .el-button { margin: 0; min-height: 36px; }
.actions a { color: #165ca7; font-size: .88rem; }
.actions a:hover { text-decoration: underline; }
.error { color: #ae221e; }
@media (max-width: 750px), (min-width: 900px) and (max-width: 1020px) {
  .editor { grid-template-columns: minmax(0, 1fr); }
  .actions .el-button { min-height: 44px; }
}
</style>
