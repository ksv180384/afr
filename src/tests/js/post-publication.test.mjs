import assert from 'node:assert/strict';
import test from 'node:test';
import {
  dateLabel, monthDays, nextSlot, profileMinute, roundUpToSlot, shiftDay, shiftMonth, slotMinutes,
} from '../../resources/js/App/Components/Form/dateTimePicker.js';
import { postFormErrors, PUBLICATION_INTERVAL } from '../../resources/js/App/Pages/Post/Components/postFormValidation.js';

test('calendar uses Monday as the first day and includes leap days', () => {
  const february = monthDays('2028-02');
  assert.equal(february.length, 29);
  assert.deepEqual(february.at(-1), { day: '2028-02-29', number: 29, column: 2 });
  assert.equal(monthDays('2027-02').length, 28);
  assert.equal(monthDays('2027-02')[0].column, 1);
  assert.equal(monthDays('2026-11')[0].column, 7);
  assert.equal(dateLabel('2027-01-03'), '3 января 2027');
});

test('arrows, shortcuts and suggested time can cross the end of the year', () => {
  assert.equal(shiftMonth('2026-12', 1), '2027-01');
  assert.equal(shiftMonth('2027-01', -1), '2026-12');
  assert.equal(shiftDay('2026-12-28', 7), '2027-01-04');
  assert.equal(nextSlot('Europe/Moscow', PUBLICATION_INTERVAL, new Date('2026-12-31T20:31:00Z')), '2027-01-01T00:00');
});

test('only future half-hour cron runs are suggested, including at the boundary', () => {
  const next = time => nextSlot('Europe/Moscow', PUBLICATION_INTERVAL, new Date('2026-12-13T' + time + 'Z'));
  assert.deepEqual(slotMinutes('2026-12-13', 'Europe/Moscow', PUBLICATION_INTERVAL), ['00', '30']);
  assert.equal(next('10:00:00'), '2026-12-13T13:30');
  assert.equal(next('10:29:59'), '2026-12-13T13:30');
  assert.equal(next('10:30:00'), '2026-12-13T14:00');
  assert.equal(next('10:59:59'), '2026-12-13T14:00');
  assert.equal(nextSlot('Europe/Paris', PUBLICATION_INTERVAL, new Date('2027-03-28T00:59:59Z')), '2027-03-28T03:00');
});

test('the picker aligns old values to the next run and respects fractional timezone offsets', () => {
  const options = slotMinutes('2026-12-31', 'Europe/Moscow', PUBLICATION_INTERVAL);
  assert.equal(roundUpToSlot('2026-12-31T23:30', options), '2026-12-31T23:30');
  assert.equal(roundUpToSlot('2026-12-31T23:31', options), '2027-01-01T00:00');
  assert.equal(roundUpToSlot('2026-12-31T23:05', options), '2026-12-31T23:30');
  assert.deepEqual(slotMinutes('2026-12-31', 'Asia/Kathmandu', PUBLICATION_INTERVAL), ['15', '45']);
  assert.equal(nextSlot('Asia/Kathmandu', PUBLICATION_INTERVAL, new Date('2026-12-31T10:14:00Z')), '2026-12-31T16:15');
});

test('today and current time come from the profile even across midnight and DST', () => {
  const now = new Date('2026-12-31T21:05:00Z');
  assert.equal(profileMinute('Europe/Moscow', now), '2027-01-01T00:05');
  assert.equal(profileMinute('America/Los_Angeles', now), '2026-12-31T13:05');
  assert.equal(profileMinute('Europe/Paris', new Date('2027-03-28T01:00:00Z')), '2027-03-28T03:00');
});

const post = { title: 'Bonjour', text: 'Bienvenue !', status: { id: 1 }, timezone: 'Europe/Moscow' };

test('the form reports all empty fields together, ignoring whitespace and invisible editor characters', () => {
  const issues = postFormErrors({ ...post, title: '  ', text: '\n\u00a0\u200b', scheduling: true });
  assert.deepEqual(Object.keys(issues), ['title', 'content', 'scheduled_at']);
  assert.deepEqual(Object.keys(postFormErrors({ ...post, title: 'a', text: '  é ' })), ['title', 'content']);
  assert.deepEqual(Object.keys(postFormErrors({ ...post, status: null })), ['status_id']);
  assert.deepEqual(postFormErrors({ ...post, text: 'Ça' }), {});
});

test('only scheduled submissions require a date and a pending post may keep its original deadline', () => {
  const scheduledAt = '2000-01-01T10:00';
  assert.deepEqual(postFormErrors({ ...post, scheduledAt }), {});
  assert.ok(postFormErrors({ ...post, scheduling: true, scheduledAt }).scheduled_at);
  assert.deepEqual(postFormErrors({ ...post, scheduling: true, scheduledAt, previous: scheduledAt }), {});
  assert.deepEqual(postFormErrors({ ...post, scheduling: true, scheduledAt: '2099-12-31T10:00' }), {});
  assert.deepEqual(postFormErrors({ ...post, scheduling: true, scheduledAt: '2099-12-31T10:30' }), {});
  assert.ok(postFormErrors({ ...post, scheduling: true, scheduledAt: '2099-12-31T10:35' }).scheduled_at);
});
