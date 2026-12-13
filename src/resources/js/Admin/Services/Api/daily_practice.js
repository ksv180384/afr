import { get, post } from '@/Admin/Services/Api/query';
import { withSessionToken } from './withSessionToken.js';
const base = '/admin/daily-practice';
const pronunciation = base + '/pronunciation';
const sessionSubmit = withSessionToken(() => get(base + '/session-token'));
function submit(url, data, config = {}) {
  return sessionSubmit(token => post(url, data, token
    ? { ...config, headers: { ...config.headers, 'X-CSRF-TOKEN': token } }
    : config));
}

async function pronunciationStatus(keys = [], url = pronunciation + '/status') {
  const status = await get(url, { params: { keys }, notifyValidationError: false });
  if (!Array.isArray(status?.jobs) || !Number.isInteger(status.pending) || !Number.isInteger(status.failed)
    || !Number.isInteger(status.coverage?.ready) || !Number.isInteger(status.coverage?.total)
    || !status.files || typeof status.files !== 'object') {
    throw new Error('Не удалось получить статус очереди озвучки.');
  }
  return status;
}

async function generatePronunciation(data, url = pronunciation + '/generate') {
  const result = await submit(url, data, { notifyValidationError: false });
  if (!Number.isInteger(result?.added)) throw new Error('Не удалось подтвердить добавление в очередь озвучки.');
  return result;
}

export default {
  pronunciationStatus,
  generatePronunciation,
  stopPronunciation: () => submit(pronunciation + '/stop', {}, { notifyValidationError: false }),
  removePronunciation: () => submit(pronunciation + '/remove-recordings', { confirmed: true }, { notifyValidationError: false }),
  action: (path, data = {}) => submit(base + '/' + path, data),
  dialogueAudioAction: (path, data = {}) => submit(base + '/' + path, data, { notifyValidationError: false }),
  template: (name) => get(base + '/templates/' + name),
  diff: (id) => get(base + '/catalog/' + id + '/diff'),
  upload: (path, file, fields = {}) => {
    const data = new FormData();
    data.append('file', file);
    for (const [key, value] of Object.entries(fields)) data.append(key, value ?? '');
    return submit(base + '/' + path, data, { headers: { 'Content-Type': undefined } });
  },
};
