import axios from 'axios';

export async function savePostcards(cards) {
  const { data } = await axios.post(route('admin.daily-postcards.store'), { cards });
  if (!cards.every(card => typeof data?.results?.[card.day_key]?.created === 'boolean' || data?.results?.[card.day_key]?.error)) {
    throw new Error('Сайт не подтвердил сохранение. Проверьте вход в админку и повторите попытку.');
  }
  return data.results;
}
