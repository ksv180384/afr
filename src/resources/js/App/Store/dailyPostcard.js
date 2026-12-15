import { useEventListener } from '@vueuse/core';
import { defineStore } from 'pinia';
import { shallowRef } from 'vue';
import { readPostcard } from '../../Helpers/dailyPostcards.js';

const openedKey = 'afr:daily-postcard:opened-on';

export const useDailyPostcardStore = defineStore('daily-postcard', () => {
  const card = shallowRef(null);
  const opened = shallowRef(false);
  let currentDate;
  let request;

  useEventListener('storage', event => {
    if (event.key === openedKey || event.key === null) {
      opened.value = event.newValue === currentDate;
    }
  });

  function markOpened() {
    if (!card.value || opened.value) return;
    opened.value = true;
    try {
      localStorage.setItem(openedKey, currentDate);
    } catch {
      // When storage is blocked, keep the state across page visits in Pinia.
    }
  }

  async function load(key, year = new Date().getFullYear()) {
    // The API repeats MM-DD annually, but an opening belongs to one local date.
    const date = year + '-' + key;
    // Both the result and an in-flight request survive header remounts.
    if (date === currentDate) return;
    currentDate = date;
    try {
      opened.value = localStorage.getItem(openedKey) === date;
    } catch {
      opened.value = false;
    }
    card.value = null;
    request?.abort();
    const controller = new AbortController();
    request = controller;
    try {
      const result = await readPostcard(key, controller.signal);
      if (!controller.signal.aborted) card.value = result;
    } catch {
      if (!controller.signal.aborted) currentDate = undefined;
    } finally {
      if (request === controller) request = undefined;
    }
  }

  return { card, opened, load, markOpened };
});
