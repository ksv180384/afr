import axios from 'axios';

export function dayKey(date) {
  return [date.getMonth() + 1, date.getDate()].map(number => String(number).padStart(2, '0')).join('-');
}

export function dayLabel(key) {
  const [month, day] = key.split('-').map(Number);
  return new Date(2000, month - 1, day).toLocaleDateString('ru-RU', { month: 'long', day: 'numeric' });
}

export async function readPostcard(key, signal) {
  const { data } = await axios.get(route('postcards.show', { day: key }), { signal });
  if (!data || !Object.hasOwn(data, 'postcard')) throw new Error('Не удалось загрузить открытку.');
  return data.postcard;
}
