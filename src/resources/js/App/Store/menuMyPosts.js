export default [
  {
    name: 'user.posts',
    params: null,
    title: 'Все мои посты',
    shortTitle: 'Все посты'
  },
  {
    name: 'user.posts',
    params: { status: 'published' },
    title: 'Опубликованные'
  },
  {
    name: 'user.posts',
    params: { status: 'draft' },
    title: 'Черновики'
  },
  {
    name: 'user.posts',
    params: { status: 'scheduled' },
    title: 'Отложенные'
  },
  {
    name: 'user.posts',
    params: { status: 'under-moderation' },
    title: 'На модерации'
  },
  {
    name: 'user.posts',
    params: { status: 'hidden' },
    title: 'Скрытые'
  },
];
