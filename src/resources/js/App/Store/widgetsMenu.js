import { defineAsyncComponent } from 'vue';
import writingIcon from '@/App/Components/Header/Sidebar/assets/writing.svg';
import listeningIcon from '@/App/Components/Header/Sidebar/assets/listening.svg';

export const writingWidget = {
  name: 'widget.learning-write',
  title: 'Написать по-французски',
  description: 'Напишите слово по-французски.',
  icon: writingIcon,
  exercise: defineAsyncComponent(() => import('@/App/Components/Words/AfrWritingQuiz.vue')),
};

export const listeningWidget = {
  name: 'widget.check-yourself',
  title: 'Узнать на слух',
  description: 'Послушайте слово и выберите перевод.',
  icon: listeningIcon,
  exercise: defineAsyncComponent(() => import('@/App/Components/CheckYourself/AfrListeningQuiz.vue')),
};

export default [writingWidget, listeningWidget];
