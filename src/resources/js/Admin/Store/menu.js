import {
  Calendar, ChatDotRound, ChatLineRound, ChatLineSquare, CircleCheck, Collection, Cpu, DataAnalysis,
  EditPen, Files, Headset, Management, Message, Mic, Notebook, Postcard, Present, PriceTag, Reading, Search,
  Brush, SetUp, Upload, User,
} from '@element-plus/icons-vue';

export const menu = [
  {
    title: 'Обучение',
    items: [
      { name: 'admin.daily-practice.index', branch: 'admin.daily-practice', title: 'Практика', icon: Calendar, keywords: 'задания на сегодня' },
      { name: 'admin.daily-practice.reports', title: 'Обращения учеников', icon: ChatDotRound },
      { name: 'admin.lessons', title: 'Уроки', icon: Reading },
      { name: 'admin.books', title: 'Книги', icon: Headset },
      { name: 'admin.grammars', title: 'Грамматика', icon: Notebook },
      { name: 'admin.dictionary', title: 'Словарь', icon: Collection },
      { name: 'admin.transcription', title: 'Транскрипция', icon: Mic },
    ],
  },
  {
    title: 'Публикации',
    items: [
      { name: 'admin.posts', title: 'Посты', icon: EditPen },
      { name: 'admin.posts-comments', title: 'Комментарии к постам', icon: ChatLineSquare },
      { name: 'admin.post-tags.index', title: 'Теги постов', icon: PriceTag },
      { name: 'admin.posts-statuses', branch: 'admin.post-status', title: 'Статусы постов', icon: CircleCheck },
      { name: 'admin.daily-postcards.index', title: 'Открытки дня', icon: Postcard },
      { name: 'admin.proverbs', branch: 'admin.proverb', title: 'Пословицы', icon: Files },
      { name: 'admin.new-year-wishes.index', branch: 'admin.new-year-wishes', title: 'Новогодние пожелания', icon: Present, keywords: 'поздравления новый год перевод' },
    ],
  },
  {
    title: 'Музыка',
    items: [
      { name: 'admin.songs', branch: 'admin.song', title: 'Песни', icon: Headset },
      { name: 'admin.artists', title: 'Исполнители', icon: User },
      { name: 'admin.songs-comments', title: 'Комментарии к песням', icon: ChatLineRound },
      { name: 'admin.songs-undiscovered', title: 'Ненайденные песни', icon: Search },
      { name: 'admin.karaoke-upload-logs', title: 'Загрузки караоке', icon: Upload, keywords: 'логи' },
    ],
  },
  {
    title: 'Управление',
    items: [
      { name: 'admin.feedback', title: 'Обратная связь', icon: Message, keywords: 'обращения сообщения с сайта' },
      { name: 'admin.users', branch: 'admin.user', title: 'Пользователи', icon: User },
      { name: 'admin.referers', title: 'Посещаемость', icon: DataAnalysis },
      { name: 'admin.index', title: 'Информация', icon: Management },
      { name: 'admin.themes.index', branch: 'admin.themes', title: 'Темы сайта', icon: Brush, keywords: 'дизайн оформление новогодняя цвета' },
      { name: 'admin.migrations', title: 'Миграции', icon: SetUp },
      { name: 'admin.phpinfo', title: 'PHP info', icon: Cpu, external: true },
    ],
  },
];

const items = menu.flatMap(group => group.items);

export function activeMenuItem(currentRoute) {
  return items.find(item => item.name === currentRoute)
    ?? items.find(item => currentRoute?.startsWith((item.branch ?? item.name) + '.'));
}

export function filterMenu(search) {
  const query = search.trim().toLowerCase();
  if (!query) return menu;

  return menu.map(group => ({
    ...group,
    items: group.items.filter(item =>
      [group.title, item.title, item.keywords].some(text => text?.toLowerCase().includes(query))),
  })).filter(group => group.items.length);
}
