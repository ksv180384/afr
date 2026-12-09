import { computed, onMounted, provide, shallowRef, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { usePracticeHome } from './practiceHome.js';
import { guestWordPreview, saveGuestWordSource } from './wordTraining.js';

export function provideHomeWordTraining(props) {
  const store = usePracticeHome();
  const guest = shallowRef();
  const guestSaving = shallowRef(false);
  const form = useForm({ source: props.wordTraining.dictionary.source });
  const training = computed(() => {
    if (props.authUser || guest.value === null) return props.wordTraining;
    if (!guest.value) return null;
    const { source, words } = guest.value;
    return { dictionary: { source, has_personal: true }, words: source === 'site' ? props.wordTraining.words : words };
  });

  onMounted(() => {
    watch([() => props.authUser?.id, () => store.state.guest], async ([owner], previous, onCleanup) => {
      let active = true;
      onCleanup(() => { active = false; });
      if (owner != null) {
        guest.value = undefined;
        return;
      }
      try {
        const state = await store.guestRepository.read();
        if (active) guest.value = guestWordPreview(state, guest.value);
      } catch {
        if (active) guest.value = null;
      }
    }, { immediate: true });
  });

  async function changeDictionary(source) {
    if (form.processing || guestSaving.value) return;
    form.clearErrors();
    form.source = source;
    if (props.authUser) {
      form.put('/word/exercise-dictionary', { only: ['wordTraining'], preserveScroll: true, replace: true });
      return;
    }
    if (!guest.value) return;
    const { guestId } = guest.value;
    guestSaving.value = true;
    try {
      guest.value = await saveGuestWordSource(store.guestRepository, guestId, source);
    } catch {
      form.setError('source', 'Не удалось сохранить выбор словаря. Попробуйте ещё раз.');
    } finally {
      guestSaving.value = false;
    }
  }

  const saving = computed(() => form.processing || guestSaving.value);
  provide('homeWordTraining', {
    training, saving, changeDictionary,
    source: computed(() => saving.value ? form.source : training.value?.dictionary.source),
    error: computed(() => form.errors.source),
  });
}
