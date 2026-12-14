// Значения календаря — местные дата и время профиля, независимо от настроек устройства.
export const pad = number => String(number).padStart(2, '0');
const calendarDate = day => new Date(day + 'T00:00:00Z');
const dateKey = date => date.toISOString().slice(0, 10);

export function profileMinute(timezone, instant = new Date()) {
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).formatToParts(instant);
  const { year, month, day, hour, minute } = Object.fromEntries(parts.map(part => [part.type, part.value]));
  return year + '-' + month + '-' + day + 'T' + hour + ':' + minute;
}

export function shiftDay(day, offset) {
  const date = calendarDate(day);
  date.setUTCDate(date.getUTCDate() + offset);
  return dateKey(date);
}

export function shiftMonth(month, offset) {
  const date = calendarDate(month + '-01');
  date.setUTCMonth(date.getUTCMonth() + offset);
  return dateKey(date).slice(0, 7);
}

export function monthDays(month) {
  const start = month + '-01';
  const offset = (calendarDate(start).getUTCDay() + 6) % 7;
  const count = Number(shiftDay(shiftMonth(month, 1) + '-01', -1).slice(-2));
  return Array.from({ length: count }, (_, index) => ({
    day: month + '-' + pad(index + 1),
    number: index + 1,
    column: (offset + index) % 7 + 1,
  }));
}

export function dateLabel(day, options = { day: 'numeric', month: 'long', year: 'numeric' }) {
  return calendarDate(day).toLocaleDateString('ru-RU', { timeZone: 'UTC', ...options }).replace(/ г\.$/, '');
}

export function nextSlot(timezone, step, instant = new Date()) {
  const interval = step * 60_000;
  const timestamp = (Math.floor(instant.getTime() / interval) + 1) * interval;
  return profileMinute(timezone, new Date(timestamp));
}

export function slotMinutes(day, timezone, step) {
  // Например, при UTC+05:45 запуски в :00 и :30 UTC приходятся на :15 и :45.
  const localHour = profileMinute(timezone, calendarDate(day));
  const offset = Number(localHour.slice(14)) % step;
  return Array.from({ length: 60 / step }, (_, i) => pad(offset + i * step));
}

export function roundUpToSlot(value, options) {
  const minute = options.find(option => option >= value.slice(14));
  if (minute) return value.slice(0, 14) + minute;
  const date = new Date(value + ':00Z');
  date.setUTCHours(date.getUTCHours() + 1, Number(options[0]));
  return date.toISOString().slice(0, 16);
}
