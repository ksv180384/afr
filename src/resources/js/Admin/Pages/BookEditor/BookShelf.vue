<script setup>
import { computed, ref } from 'vue';
import { ArrowDown, ArrowRight, Clock, Collection, Document, Headset, Plus, Search, Upload } from '@element-plus/icons-vue';
import { bookCovers } from '@/App/Components/Books/covers.js';
import { clock } from '@/App/Components/Books/reading.js';
import { audioSummary, searchText } from './chapters.js';

const props = defineProps({ catalog: Array, busy: Boolean });
defineEmits(['create','open','import']);
const query = ref('');
const drafts = ref(false);
const books = computed(() => props.catalog.map(b => ({...b, ...audioSummary(b.chapters)})));
const draftCount = computed(() => books.value.filter(b => b.drafts).length);
const results = computed(() => {
  const keyword = searchText(query.value);
  return books.value.filter(b => (!drafts.value || b.drafts)
    && searchText([b.title, b.fr, b.author, b.slug].join(' ')).includes(keyword));
});
</script>

<template>
  <div class="shelf">
    <div class="shelf-top">
      <div>
        <h2>Библиотека</h2>
        <span>Выберите книгу или откройте нужную главу для редактирования.</span>
      </div>
      <div class="shelf-buttons">
        <el-button :icon="Upload" :disabled="busy" @click="$emit('import')">Импорт</el-button>
        <el-button type="primary" :icon="Plus" :disabled="busy" @click="$emit('create')">Новая книга</el-button>
      </div>
    </div>
    <div class="find">
      <el-input v-model="query" clearable :prefix-icon="Search" placeholder="Поиск по названию или автору" aria-label="Поиск книг" />
      <div class="segments">
        <button :aria-pressed="!drafts" @click="drafts=false">Все книги <b>{{ books.length }}</b></button>
        <button :aria-pressed="drafts" @click="drafts=true">С черновиками <b>{{ draftCount }}</b></button>
      </div>
    </div>
    <div v-if="results.length" class="covers">
      <article v-for="book in results" :key="book.slug">
        <button class="cover" :disabled="busy" :aria-label="'Редактировать «'+book.title+'»'" @click="$emit('open',book.slug,book.chapters[0].number)">
          <img v-if="bookCovers.has(book.slug)" :src="bookCovers.get(book.slug)" alt="" />
          <el-icon v-else :size="52"><Collection /></el-icon>
          <span><el-icon><Clock /></el-icon>{{ clock(book.ms) }}</span>
        </button>
        <div class="body">
          <small>{{ book.author }}</small>
          <h3>{{ book.title }}</h3>
          <div class="original" lang="fr">{{ book.fr }}</div>
          <div class="stats">
            <span><el-icon><Headset /></el-icon> Озвучено {{ book.recorded }} / {{ book.count }}</span>
            <b v-if="book.drafts" class="draft">Черновики · {{ book.drafts }}</b>
            <b v-else>Опубликовано</b>
          </div>
          <progress :max="book.count || 1" :value="book.recorded" aria-label="Озвучено фраз" />
        </div>
        <div class="card-foot">
          <el-dropdown trigger="click" placement="bottom-start" :disabled="busy" :max-height="315" @command="n=>$emit('open',book.slug,n)">
            <el-button text :disabled="busy" :aria-label="'Главы книги «'+book.title+'»'">
              <el-icon><Document /></el-icon>Главы · {{ book.chapters.length }}<el-icon><ArrowDown /></el-icon>
            </el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item v-for="c in book.chapters" :key="c.number" :command="c.number">
                  <div class="chapter-choice">
                    <span>{{ c.number }}. {{ c.chapter }} <em v-if="c.draft"> · Черновик</em></span>
                    <time>{{ clock(c.ms) }}</time>
                  </div>
                </el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
          <el-button type="primary" plain :disabled="busy" @click="$emit('open',book.slug,book.chapters[0].number)">Открыть <el-icon><ArrowRight /></el-icon></el-button>
        </div>
      </article>
    </div>
    <div v-else class="empty">
      <el-icon :size="38"><Collection /></el-icon>
      <h3>{{ !books.length ? 'Здесь появятся ваши книги' : 'Книги не найдены' }}</h3>
      <el-button v-if="books.length" @click="query=''; drafts=false">Сбросить фильтры</el-button>
      <span v-else>Создайте первую книгу или загрузите готовую главу.</span>
    </div>
  </div>
</template>
<style scoped>
.shelf { display:grid; gap:20px; padding:12px 4px; }
.shelf-top,.find,.stats,.card-foot,.shelf-buttons,.segments,.stats span,.cover span,.chapter-choice { display:flex; align-items:center; gap:10px; }
.shelf-top,.find,.card-foot,.stats,.chapter-choice { justify-content:space-between; }
.shelf-top,.find,.stats { flex-wrap:wrap; }
.shelf-top span,.empty span { color:#58708c; font-size:14px; }
h2,h3 { color:#122f50; font-weight:720; letter-spacing:-.025em; line-height:1.2; margin:0 0 5px; }
h2 { font-size:1.7rem; }
h3 { font-size:1.28rem; }
.shelf-buttons .el-button { height:40px; margin:0; }
.find .el-input { flex:1 1 270px; max-width:32rem; height:40px; }
.segments { border-radius:12px; padding:4px; background:#e4edf7; gap:2px; }
.segments button { padding:7px 12px; border-radius:8px; font-size:13px; font-weight:600; color:#526883; }
.segments b { margin-left:4px; }
.segments [aria-pressed=true] { background:white; color:#075985; box-shadow:0 1px 5px #14365d1c; }
.covers { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,290px),1fr)); gap:18px; }
article,.empty { min-width:0; background:#fff; border:1px solid #dce6f2; border-radius:17px; box-shadow:0 3px 9px #29466b08; }
article { display:flex; flex-direction:column; padding:8px; transition:box-shadow .16s; }
article:hover { box-shadow:0 5px 16px #163c6820; }
.cover { display:grid; place-items:center; color:#fff; background:linear-gradient(125deg,#194372,#70add6); width:100%; aspect-ratio:2.08; border-radius:11px; position:relative; overflow:hidden; }
.cover img { display:block; width:100%; height:100%; object-fit:cover; position:absolute; }
.cover span { position:absolute; right:10px; bottom:9px; gap:5px; background:#102f50e8; font:600 13px/1.35 system-ui; padding:4px 8px; border-radius:8px; font-variant-numeric:tabular-nums; }
.body { flex:1; display:flex; flex-direction:column; padding:15px 9px 16px; }
small { color:#376491; font-size:13px; font-weight:550; margin-bottom:5px; }
.original { font:italic 1.03rem/1.35 Georgia,serif; color:#62748a; margin-bottom:19px; }
.stats { gap:4px; color:#516781; font-size:12px; margin-top:auto; }
.stats span { gap:4px; }
.stats b { color:#13735b; background:#ecf9f4; font-weight:600; padding:3px 6px; border-radius:7px; }
.stats .draft,.chapter-choice em { color:#8d550b; background:#fff5da; font-style:normal; }
progress { appearance:none; width:100%; height:5px; background:#dfeafa; margin-top:9px; border:0; border-radius:5px; overflow:hidden; color:#288fc3; }
progress::-webkit-progress-bar { background:#e7eff8; }
progress::-webkit-progress-value { background:#2a93bd; border-radius:6px; }
progress::-moz-progress-bar { background:#2a93bd; }
.card-foot { margin-top:auto; border-top:1px solid #edf2f7; padding:10px 6px 4px 0; gap:4px; }
.card-foot .el-button { padding:0 10px; min-height:36px; }
.card-foot .el-icon { margin:0 4px; }
.chapter-choice { width:min(70vw,295px); min-width:0; overflow-wrap:anywhere; white-space:normal; padding:4px 0; }
.chapter-choice time { flex:none; color:#476280; font-size:12px; }
.empty { padding:4rem 1rem; text-align:center; color:#7796bc; }
.empty h3 { margin:.75rem 0 1rem; }
@media(max-width:600px) {
  .shelf { padding:6px 0; gap:15px; }
  .shelf-top,.find { align-items:stretch; gap:12px; }
  .shelf-buttons,.segments { width:100%; }
  .shelf-buttons .el-button,.segments button { flex:1; padding-inline:5px; }
  .card-foot .el-button { min-height:42px; }
}
</style>
