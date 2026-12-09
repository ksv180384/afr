<script setup>
// import { onMounted } from 'vue';
// import { speak } from '@/Helpers/helper';

import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DailySessionCard from '@/App/Components/Learning/DailySessionCard.vue';
import AfrHeader from '@/App/Components/Header/AfrHeader.vue';
import AfrFooter from '@/App/Components/Footer/AfrFooter.vue';
import AfrCard from '@/App/Components/Card/AfrCard.vue';
import AfrWords from '@/App/Components/Words/AfrWords.vue';
import AfrProverb from "@/App/Components/Proverb/AfrProverb.vue";
import AfrAnecdote from '@/App/Components/Anecdote/AfrAnecdote.vue';
import AfrLearningWrite from '@/App/Components/AfrLearningWrite.vue';
import AfrCheckYourself from '@/App/Components/CheckYourself/AfrCheckYourself.vue';

const page=usePage();
const props = defineProps({
  showDailyPractice: {type:Boolean,default:false},
  words: { type: Array, default: [] },
  proverb: { type: Object, default: null },
  authUser: { type: Object, default: null },
});

// Запускаем пустую функцию проговаривания текста для подгрузки массива
// со списком поддерживаемых языков
// onMounted(() => {
//   speak('');
// });
const dailyVisible=computed(()=>props.showDailyPractice && page.props?.daily_practice_enabled===true);
</script>
<template>
  <div class="layout-two">

    <afr-header :auth-user="authUser"/>

    <div class="container-max layout-two-center" :class="{ 'with-daily': dailyVisible }">
      <div class="sidebar-container">
        <daily-session-card v-if="dailyVisible" :auth-user="authUser" />
        <div class="left-container">

          <afr-card header="Слова">
            <afr-words :words="words"/>
          </afr-card>

          <afr-card>
            <div class="flex gap-2">
              <afr-learning-write/>
              <afr-check-yourself/>
            </div>
          </afr-card>

          <afr-card header="Анекдот">
            <afr-anecdote/>
          </afr-card>

        </div>
      </div>
      <div class="content-container">

        <template v-if="proverb">
          <afr-card header="Пословица" class="proverb-container">
            <afr-proverb :proverb="proverb"/>
          </afr-card>
        </template>

        <slot/>

      </div>
    </div>

    <afr-footer/>

  </div>
</template>

<style scoped>
.layout-two{
  @apply flex min-h-screen pt-[57px] flex-col;
}

.layout-two-center{
  @apply flex flex-1 gap-0.5;
}

.left-container{
  @apply hidden lg:flex flex-col gap-0.5;
  width: 280px;
}

.content-container{
  @apply flex-1 flex flex-col gap-0.5 min-h-full;
}

.proverb-container{
  @apply hidden lg:block;
}
.content-container { min-width:0; }
.sidebar-container { display:contents; }
.with-daily { display:grid; grid-template-columns:minmax(0,1fr); grid-template-rows:auto 1fr; align-items:start; width:100%; }
.with-daily .sidebar-container { display:flex; flex-direction:column; gap:2px; min-width:0; }
@media(min-width:1024px) {
  .with-daily { grid-template-columns:280px minmax(0,1fr); grid-template-rows:1fr; }
}
.home-layout .layout-two-center { @apply gap-1 p-1 sm:px-2; }
.home-layout .content-container,
.home-layout .left-container,
.home-layout .with-daily .sidebar-container { @apply gap-1; }
.home-layout .proverb-container {
  @apply rounded-sm border border-sky-100 bg-sky-50 px-6 py-2 shadow-sm;
}
.home-layout .proverb-container :deep(.header) { @apply bg-transparent p-0 text-sky-800; }
.home-layout .proverb-container :deep(.body) { @apply bg-transparent px-0 pb-0 pt-1.5; }
</style>
