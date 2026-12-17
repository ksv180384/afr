import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { bindAudioVolume, siteVolume } from '@/App/Learning/audioVolume.js';

export function useMediaVolume(media) {
  watch(media, (element, _, cleanup) => {
    if (element) cleanup(bindAudioVolume(element));
  }, { flush: 'sync' });
}

export function useAudioVolume() {
  const percent = ref(100);
  let unsubscribe;
  onMounted(() => {
    unsubscribe = siteVolume().subscribe(value => { percent.value = Math.round(value * 100); });
  });
  onBeforeUnmount(() => unsubscribe?.());
  return {
    percent,
    setPercent: value => siteVolume().set(value / 100),
    toggle: () => siteVolume().toggle(),
  };
}
