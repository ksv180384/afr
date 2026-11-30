<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AfrDialog from '@/App/Components/Dialog/AfrDialog.vue';
import AdminLayout from '@/Admin/Layouts/AdminLayout.vue';

defineProps({
  authUser: { type: Object, required: true },
  tags: { type: Array, required: true },
});

const create = useForm({ title: '' });
const edit = useForm({ title: '' });
const editing = ref(null);
const removal = useForm({});
const tagToRemove = ref(null);
const confirmOpen = ref(false);
const newTagInput = ref(null);

function confirmRemoval(tag) {
  tagToRemove.value = tag;
  confirmOpen.value = true;
}

function remove() {
  if (!tagToRemove.value || removal.processing) return;
  removal.delete(route('admin.post-tags.destroy', tagToRemove.value.id), {
    preserveScroll: true,
    onSuccess: () => {
      confirmOpen.value = false;
      tagToRemove.value = null;
    },
  });
}

function add() {
  create.post(route('admin.post-tags.store'), { preserveScroll: true, onSuccess: () => create.reset() });
}
function start(tag) {
  edit.clearErrors();
  edit.title = tag.title;
  editing.value = tag.id;
}
function save() {
  edit.put(route('admin.post-tags.update', editing.value), { preserveScroll: true, onSuccess: () => { editing.value = null; } });
}
</script>

<template>
  <admin-layout :auth-user="authUser" title="Теги постов">
    <Head title="Теги постов — Панель администратора" />
    <div class="mx-auto grid w-full max-w-3xl gap-5 px-3 py-4">
      <form class="rounded border bg-white p-4" @submit.prevent="add">
        <label for="new-post-tag" class="mb-2 block font-semibold">Новый тег</label>
        <div class="flex flex-wrap items-center gap-2">
          <el-input id="new-post-tag" ref="newTagInput" v-model="create.title" class="min-w-0 flex-1" maxlength="80" placeholder="Название тега" />
          <el-button type="primary" native-type="submit" :disabled="!create.title.trim()" :loading="create.processing">Добавить</el-button>
        </div>
        <p v-if="create.errors.title" class="mt-2 text-sm text-red-700" role="alert">{{ create.errors.title }}</p>
      </form>
      <section class="rounded border bg-white">
        <h2 class="border-b px-4 py-3 font-semibold">Доступные теги</h2>
        <p v-if="!tags.length" class="p-4 text-sm text-slate-600">Добавьте первый тег, чтобы авторы могли выбрать его в форме поста.</p>
        <ul class="divide-y">
          <li v-for="tag in tags" :key="tag.id" class="px-4 py-3">
            <form v-if="editing === tag.id" @submit.prevent="save">
              <div class="flex flex-wrap items-center gap-2">
                <el-input v-model="edit.title" aria-label="Название тега" maxlength="80" class="min-w-0 flex-1" />
                <el-button type="primary" native-type="submit" :loading="edit.processing" :disabled="!edit.title.trim()">Сохранить</el-button>
                <el-button :disabled="edit.processing" @click="editing = null">Отмена</el-button>
              </div>
              <p v-if="edit.errors.title" class="mt-2 text-sm text-red-700" role="alert">{{ edit.errors.title }}</p>
            </form>
            <div v-else class="flex flex-wrap items-center justify-between gap-2">
              <div class="min-w-0">
                <div class="break-words font-medium">{{ tag.title }}</div>
                <div class="text-xs text-slate-500">Постов с тегом: {{ tag.posts_count }}</div>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <el-button size="small" @click="start(tag)">Переименовать</el-button>
                <el-button size="small" type="danger" plain class="!ml-0" :aria-label="'Удалить тег «' + tag.title + '»'"
                  @click="confirmRemoval(tag)">Удалить</el-button>
              </div>
            </div>
          </li>
        </ul>
      </section>
    </div>
    <afr-dialog v-model="confirmOpen" width="26rem" @closed="!tagToRemove && newTagInput?.focus()">
      <template #header>Удалить тег?</template>
      <p v-if="tagToRemove" class="break-words text-sm leading-relaxed">
        Тег «{{ tagToRemove.title }}» будет удалён из справочника.
        <template v-if="tagToRemove.posts_count">Он также исчезнет из постов ({{ tagToRemove.posts_count }}).</template>
      </p>
      <template #footer>
        <div class="flex justify-end gap-2">
          <el-button autofocus :disabled="removal.processing" @click="confirmOpen = false">Отмена</el-button>
          <el-button type="danger" :loading="removal.processing" @click="remove">Удалить тег</el-button>
        </div>
      </template>
    </afr-dialog>
  </admin-layout>
</template>
