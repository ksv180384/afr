<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Check, Search } from '@element-plus/icons-vue';
import { missingFields, searchText } from './chapters.js';

const props = defineProps({ rows: Array, voices: Object, active: Number, busy: Boolean });
const emit = defineEmits(['select']);
const query = ref('');
const filter = ref('all');
const list = ref();
const entries = computed(() => props.rows.map((row, i) => ({
  row, i, name:props.voices[row.voice], missing:missingFields(row),
})));
const shown = computed(() => {
  const keyword = searchText(query.value);
  return entries.value.filter(({row, i, name, missing}) => {
    if (filter.value === 'audio' && row.take) return false;
    if (filter.value === 'unfinished' && !missing.length) return false;
    if (/^\d+$/.test(keyword)) return i + 1 === Number(keyword);
    return !keyword || searchText([row.fr,row.translation,name].join(' ')).includes(keyword);
  });
});
function showCurrent() {
  if (!shown.value.some(({i}) => i === props.active)) {
    query.value = '';
    filter.value = 'all';
  }
  nextTick(() => {
    const node = list.value?.querySelector('[aria-current=true]');
    if (!node) return;
    const rect = node.getBoundingClientRect();
    const box = list.value.getBoundingClientRect();
    if (rect.top < box.top || rect.bottom > box.bottom) list.value.scrollTop += rect.top - box.top - box.height / 3;
  });
}
watch(() => props.active, showCurrent);
defineExpose({ showCurrent });
</script>

<template>
  <nav aria-label="Фразы главы">
    <div class="top">
      <div class="row"><strong>Фразы главы</strong><span>{{ shown.length }} из {{ rows.length }}</span></div>
      <el-input v-model="query" clearable :prefix-icon="Search" placeholder="Текст, голос или номер" aria-label="Поиск фразы" />
      <div class="switches">
        <button v-for="[key,title] in [['all','Все'],['audio','Без аудио'],['unfinished','Доработать']]" :key="key"
          :aria-pressed="filter===key" @click="filter=key">{{ title }}</button>
      </div>
    </div>
    <div ref="list" class="rows">
      <button v-for="{row,i,name,missing} in shown" :key="i" :aria-current="i===active" :disabled="busy" @click="emit('select',i)">
        <span class="row"><b>{{ i+1 }}</b><strong>{{ name }}</strong>
          <span v-if="missing.length" class="incomplete" :title="'Проверьте поля «'+missing.join('», «')+'»'">{{ row.take?'Проверить':'Без аудио' }}</span>
          <el-icon v-else color="#178162" aria-label="Готово"><Check /></el-icon>
        </span>
        <span lang="fr">{{ row.fr || 'Новая фраза' }}</span>
      </button>
      <div v-if="!shown.length" class="no-match">
        {{ query ? 'Ничего не найдено' : filter==='audio' ? 'Все фразы озвучены' : 'Все поля заполнены' }}
        <el-button text type="primary" @click="query='';filter='all'">Показать все фразы</el-button>
      </div>
    </div>
  </nav>
</template>
<style scoped>
nav { position:sticky; top:76px; min-width:0; display:flex; flex-direction:column; max-height:calc(100dvh - 92px); background:#fff; border:1px solid #dce5ef; border-radius:15px; overflow:hidden; }
.top { padding:15px; display:grid; gap:10px; }
.top .row { font-size:16px; }
.top .row span { font-size:13px; color:#5f7289; }
.switches,.row { display:flex; align-items:center; gap:6px; }
.row strong { margin-right:auto; font-weight:650; }
.switches { gap:3px; border-radius:9px; background:#edf3fa; padding:3px; }
.switches button { flex:auto; color:#4e6681; border-radius:7px; padding:6px 3px; font-size:12px; font-weight:600; }
.switches [aria-pressed=true] { color:#075985; background:white; box-shadow:0 2px 6px #14365d15; }
.rows { overflow-y:auto; overscroll-behavior:contain; scrollbar-width:thin; }
.rows button:not(.el-button) { width:100%; display:grid; text-align:left; border-top:1px solid #eef2f6; padding:12px 14px; gap:5px; font-size:13px; line-height:1.55; }
.rows button:not(.el-button):hover { background:#f6f9fd; }
.rows button[aria-current=true]:not(.el-button) { background:#e5f3ff; box-shadow:inset 4px 0 #0877b8; color:#10456c; }
.row b { color:#5b7692; font-size:12px; min-width:22px; }
[aria-current=true] b { color:#075985; }
[lang] { font-size:14px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.incomplete { color:#98570d; font-size:11px; }
.no-match { padding:18px 8px; text-align:center; font-size:14px; }
@media(max-width:850px) {
  nav { position:static; max-height:275px; }
  .top { gap:7px; padding:10px 12px; }
  .rows button:not(.el-button) { padding:9px 14px; }
  [lang] { -webkit-line-clamp:1; }
  .switches button { min-height:34px; }
}
</style>
