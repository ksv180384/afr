export default [
    {
        path: '/',
        name: 'index',
        icon: 'home',
        title: 'Главная'
    },
    {
        path: '/practice',
        name: 'practice',
        icon: 'progress',
        title: 'Практика',
        activePaths: ['/practice', '/daily']
    },
    {
        path: '/grammar',
        name: 'grammar',
        icon: 'letters-abc',
        title: 'Грамматика'
    },
    {
        path: '/dictionary',
        name: 'dictionary',
        icon: 'search',
        title: 'Словарь'
    },
    {
        path: '/books',
        name: 'books.index',
        icon: 'book',
        title: 'Книги'
    },
    {
        path: '/games',
        name: 'games',
        icon: 'gamepad',
        title: 'Игры'
    },
];

export const isMenuItemActive = (url, item) => {
    const path = url.split(/[?#]/)[0];
    return (item.activePaths || [item.path]).some(section =>
        path === section || (section !== '/' && path.startsWith(section + '/'))
    );
};
