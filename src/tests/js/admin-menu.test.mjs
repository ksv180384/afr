import test from 'node:test';
import assert from 'node:assert/strict';
import { activeMenuItem, filterMenu, menu } from '../../resources/js/Admin/Store/menu.js';
import publicMenu from '../../resources/js/App/Store/menu.js';

test('lessons stay in the admin menu only', () => {
  assert.equal(activeMenuItem('admin.lessons.edit')?.name, 'admin.lessons');
  assert.equal(publicMenu.some(item => item.name === 'lessons' || item.path === '/lessons'), false);
});

test('highlights the current admin section on nested pages without matching similar route names', () => {
  for (const [current, expected] of [
    ['admin.daily-practice.reports', 'admin.daily-practice.reports'],
    ['admin.feedback', 'admin.feedback'],
    ['admin.new-year-wishes.index', 'admin.new-year-wishes.index'],
    ['admin.daily-practice.versions.show', 'admin.daily-practice.index'],
    ['admin.dictionary.pronunciation.index', 'admin.dictionary'],
    ['admin.user.show', 'admin.users'],
    ['admin.post-status.edit', 'admin.posts-statuses'],
    ['admin.song.create', 'admin.songs'],
    ['admin.songs-comments', 'admin.songs-comments'],
    ['admin.posts-comments', 'admin.posts-comments'],
  ]) {
    assert.equal(activeMenuItem(current)?.name, expected);
  }
  assert.equal(activeMenuItem('admin.songs-other'), undefined);
  assert.equal(activeMenuItem(), undefined);
});

test('finds admin links by title, section and earlier menu names and drops empty groups', () => {
  const found = filterMenu('  КОММЕНТАРИИ ');
  assert.deepEqual(found.map(group => group.items.map(item => item.name)), [['admin.posts-comments'], ['admin.songs-comments']]);
  assert.equal(filterMenu('Музыка')[0].items.length, 5);
  assert.equal(filterMenu('задания')[0].items[0].name, 'admin.daily-practice.index');
  assert.equal(filterMenu('поздравления')[0].items[0].name, 'admin.new-year-wishes.index');
  assert.deepEqual(filterMenu('обращения').flatMap(group => group.items.map(item => item.name)),
    ['admin.daily-practice.reports', 'admin.feedback']);
  assert.deepEqual(filterMenu('несуществующий раздел'), []);
  assert.equal(filterMenu('   '), menu);
});
