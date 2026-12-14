import { profileMinute, slotMinutes } from '../../../Components/Form/dateTimePicker.js';

export const PUBLICATION_INTERVAL = 30;

export function postFormErrors({ title, text, status, scheduling, scheduledAt, previous, timezone }) {
  const issues = {};
  const heading = title.trim();
  if (!heading) issues.title = 'Добавьте заголовок поста.';
  else if ([...heading].length < 2) issues.title = 'В заголовке нужно хотя бы два символа.';

  const visible = text.replace(/[\s\p{Z}\p{Cf}]/gu, '');
  if (!visible) issues.content = 'Напишите текст поста.';
  else if ([...visible].length < 2) issues.content = 'Добавьте ещё один символ в текст поста.';

  if (!status) issues.status_id = 'Выберите, когда опубликовать пост, или сохраните его как черновик.';
  if (scheduling) {
    if (!scheduledAt) issues.scheduled_at = 'Выберите дату и время публикации.';
    else if (scheduledAt !== previous && scheduledAt <= profileMinute(timezone)) {
      issues.scheduled_at = 'Это время уже прошло. Выберите более позднее время.';
    } else if (scheduledAt !== previous
      && !slotMinutes(scheduledAt.slice(0, 10), timezone, PUBLICATION_INTERVAL).includes(scheduledAt.slice(14))) {
      issues.scheduled_at = 'Выберите время из календаря. Посты выходят каждые 30 минут.';
    }
  }
  return issues;
}
