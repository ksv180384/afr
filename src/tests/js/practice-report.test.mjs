import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import { reportAnswerText } from '../../resources/js/App/Learning/playerUi.js';

test('answer previews show the entered text and selected labels, and ignore empty drafts', () => {
  const words = [{id:'first',text:'Bonjour'},{id:'second',text:'Marie'}];
  const translations = [{id:'ru',text:'Здравствуйте'}];
  assert.equal(reportAnswerText({}, {value:'  '}),'');
  assert.equal(reportAnswerText({}, {value:'  À bientôt !  '}),'  À bientôt !  ');
  assert.equal(reportAnswerText({choices:words}, {choice_id:''}),'');
  assert.equal(reportAnswerText({choices:words}, {choice_id:'second'}),'Marie');
  assert.equal(reportAnswerText({tokens:words}, {token_ids:[]}),'');
  assert.equal(reportAnswerText({tokens:words}, {token_ids:['second','first']}),'Marie Bonjour');
  assert.equal(reportAnswerText({left_items:words,right_items:translations}, {pairs:[]}),'');
  assert.equal(reportAnswerText({left_items:words,right_items:translations}, {pairs:[{left_id:'first',right_id:'ru'}]}),'Bonjour ↔ Здравствуйте');
});

test('admin reports show the submitted answer, current solution and a fallback for older choices', async () => {
  const root = fileURLToPath(new URL('../../', import.meta.url));
  const server = await createServer({ configFile: false, root, cacheDir: root + 'node_modules/.vite-tests/report-answer',
    optimizeDeps: { noDiscovery: true, include: [] }, plugins: [vue()], resolve: { alias: { '@': root + 'resources/js' } },
    server: { middlewareMode: true, hmr: false }, appType: 'custom', logLevel: 'error' });
  try {
    const { default: ReportAnswer } = await server.ssrLoadModule('/resources/js/Admin/Pages/DailySession/ReportAnswer.vue');
    const render = (answer, task) => renderToString(createSSRApp(ReportAnswer, { answer, task }));
    const choices = [{ id: 'c1', text: 'Bonjour !' }, { id: 'c0', text: 'Je m’appelle Paul.' }];
    const task = { type: 'single_choice', instruction: 'Как представиться?', choices, correct_choice_id: 'c1', lesson_updated: true };
    const legacy = await render({ choice_id: 'c0' }, task);
    assert.match(legacy, /Как представиться\?/);
    assert.match(legacy, /Ответ ученика.*Je m’appelle Paul\..*Ответ в задании.*Bonjour !/s);
    assert.match(legacy, /занятие обновляли/);
    assert.doesNotMatch(legacy, /choice_id|c0/);
    const saved = await render({ choice_id: 'c0', value: 'Сохранённый ответ' }, task);
    assert.match(saved, /Сохранённый ответ/);
    assert.doesNotMatch(saved, /Je m’appelle Paul/);
    assert.match(await render({ choice_id: 'c0' }), /Вариант «c0» не найден/);
    assert.match(await render({ value: '<b>Été<\/b>' }), /&lt;b&gt;Été&lt;\/b&gt;/);
    assert.match(await render({ token_ids: ['c1', 'c0'] }, { tokens: choices }), /Bonjour ! Je m’appelle Paul\./);
    assert.match(await render({ pairs: [{ left_id: 'c1', right_id: 'ru' }] },
      { left_items: choices, right_items: [{ id: 'ru', text: 'Здравствуйте!' }] }), /Bonjour ! ↔ Здравствуйте!/);
  } finally { await server.close(); }
});

test('report form requires the authenticated page identity',async()=>{
  const root=fileURLToPath(new URL('../../',import.meta.url));
  const server=await createServer({configFile:false,root,cacheDir:root+'node_modules/.vite-tests/practice-report',optimizeDeps:{noDiscovery:true,include:[]},plugins:[vue()],resolve:{alias:{'@':root+'resources/js'}},server:{middlewareMode:true,hmr:false},appType:'custom',logLevel:'error'});
  try {
    const {default:Report}=await server.ssrLoadModule('/resources/js/App/Components/Learning/PracticeReport.vue');
    const render=async (user, report={})=>{
      const result=await createInertiaApp({page:{component:'ReportAccess',url:'/daily',version:'test',props:{auth:{user},...report}},resolve:()=>Report,render:renderToString,
        setup:({App,props,plugin})=>createSSRApp({render:()=>h(App,props)}).use(plugin)});
      return result.body;
    };
    assert.doesNotMatch(await render(null),/<form|<textarea|Сообщить об ошибке/);
    const authorized=await render({id:7});
    assert.match(authorized,/<form/);
    assert.match(authorized,/Сообщить об ошибке/);
    assert.match(authorized,/Отправить сообщение/);
    assert.doesNotMatch(await render(null),/<form|<textarea|Сообщить об ошибке/);
    const draft = {taskId:'Q1',task:{choices:[{id:'a',text:'Bonjour'}]}};
    const noAnswer = await render({id:7},{...draft,answer:{choice_id:''}});
    assert.doesNotMatch(noAnswer,/Приложить введённый ответ/);
    assert.match(noAnswer,/Ответ можно приложить после ввода или выбора/);
    const withAnswer = await render({id:7},{...draft,answer:{choice_id:'a'}});
    assert.match(withAnswer,/Приложить введённый ответ/);
    assert.match(withAnswer,/aria-checked="false"/);
    assert.match(withAnswer,/Без вложения/);
    assert.match(withAnswer,/class="answer-preview-text"[^>]*>Bonjour<\/p>/);
  } finally { await server.close(); }
});
