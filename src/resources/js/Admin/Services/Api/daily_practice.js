import { get, post } from '@/Admin/Services/Api/query';
const base = '/admin/daily-practice';
const pronunciation = base + '/pronunciation';

async function pronunciationStatus(keys = []) {
  const status = await get(pronunciation + '/status', { params: { keys } });
  if (!Array.isArray(status?.jobs) || !Number.isInteger(status.pending) || !Number.isInteger(status.failed)
    || !Number.isInteger(status.coverage?.ready) || !Number.isInteger(status.coverage?.total)
    || !status.files || typeof status.files !== 'object') {
    throw new Error('Не удалось получить статус очереди озвучки.');
  }
  return status;
}

async function generatePronunciation(data) {
  const submit = () => post(pronunciation + '/generate', data);
  let result;
  try {
    result = await submit();
  } catch (error) {
    if (error.response?.status !== 419) throw error;
    // Laravel rejected this submission before enqueueing it. A GET renews the CSRF cookie.
    await pronunciationStatus();
    result = await submit();
  }
  if (!Number.isInteger(result?.added)) throw new Error('Не удалось подтвердить добавление в очередь озвучки.');
  return result;
}

export default {
  pronunciationStatus,
  generatePronunciation,
  action: (path, data = {}) => post(base + '/' + path, data),
  template: (name) => get(base + '/templates/' + name),
  diff: (id) => get(base + '/catalog/' + id + '/diff'),
  upload: (path, file) => {
    const data = new FormData();
    data.append('file', file);
    return post(base + '/' + path, data, { headers: { 'Content-Type': undefined } });
  },
};
