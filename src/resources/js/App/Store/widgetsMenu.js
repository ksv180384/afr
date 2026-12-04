import { defineAsyncComponent } from 'vue';
import writingIcon from '@/App/Components/Header/Sidebar/assets/writing.svg';
import listeningIcon from '@/App/Components/Header/Sidebar/assets/listening.svg';

export const writingWidget = {
  name: 'widget.learning-write',
  title: 'Учимся писать',
  description: 'Напишите слово по-французски.',
  icon: writingIcon,
  exercise: defineAsyncComponent(() => import('@/App/Components/Words/AfrWritingQuiz.vue')),
};

export const listeningWidget = {
  name: 'widget.check-yourself',
  title: 'Проверь себя',
  description: 'Послушайте слово и выберите перевод.',
  icon: listeningIcon,
  exercise: defineAsyncComponent(() => import('@/App/Components/CheckYourself/AfrListeningQuiz.vue')),
};

export default [writingWidget, listeningWidget];
