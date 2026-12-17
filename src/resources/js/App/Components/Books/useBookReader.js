import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { dialogueWordAt } from '../../Learning/dialogueTiming.js';
import { prepareChapter } from './reading.js';
import { useBookmark } from './useBookmark.js';

export function useBookReader(props) {
  const { book, chapter, userId } = props;
  const { mark, save, error: bookmarkError, conflict, flush } = useBookmark(userId, book);
  const { lines, paragraphs, duration, at } = prepareChapter(chapter.sentences);
  const audio = ref(null);
  const paper = ref(null);
  const controls = ref(null);
  const time = ref(0);
  const current = computed(() => at(time.value));
  const word = computed(() => dialogueWordAt(current.value.starts, time.value - current.value.start));
  const playing = ref(false);
  const preview = ref(null);
  const single = ref(false);
  const speed = ref(1);
  const failed = ref(false);
  const help = ref(false);
  const translation = ref(true);
  const pronunciation = ref(false);
  const notes = ref(false);
  const speeds = [0.75, 0.9, 1, 1.25, 1.5];
  let frame, lastSave = -1, started = false, disposed = false;
  let scrollFrame, targetY;

  watch(conflict, changed => {
    if (!changed) return;
    started = false;
    stop();
  });

  function persist(force = false, delayed = false) {
    if (!started || preview.value !== null || single.value || disposed) return;
    if (!force && Math.abs(time.value - lastSave) < (userId ? 10000 : 2000)) return;
    lastSave = time.value;
    if (time.value >= duration) {
      started = false;
      const next = book.chapters[book.chapters.findIndex(c => c.number === chapter.number) + 1];
      save(next ? { number: next.number, ms: 0 } : null);
      return;
    }
    save({ number: chapter.number, ms: Math.round(time.value) }, { delayed });
  }

  function cancelScroll() {
    cancelAnimationFrame(scrollFrame);
    targetY = undefined;
  }
  function reveal() {
    if (disposed || !paper.value || !controls.value) return;
    const node = paper.value.querySelector('.spoken') || paper.value.querySelector('[aria-current=true] span');
    if (!node) return;
    const rect = node.getBoundingClientRect();
    const bottom = window.matchMedia('(min-width: 1024px)').matches
      ? window.innerHeight : controls.value.getBoundingClientRect().top;
    const top = 70;
    const from = window.scrollY;
    // Measure against the destination while moving. A second word should not restart the same scroll.
    const offset = (targetY ?? from) - from;
    if (rect.top - offset >= top && rect.bottom - offset <= bottom - 30) return;
    const center = top + Math.max(0, bottom - top) * .35;
    const end = Math.max(0, Math.min(document.documentElement.scrollHeight - window.innerHeight,
      Math.round(from + rect.top - center)));
    if (end === targetY) return;
    cancelScroll();
    if (Math.abs(end - from) < 2) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      window.scrollTo(0, end);
      return;
    }
    targetY = end;
    const start = performance.now();
    const durationMs = Math.min(245, 155 + Math.abs(end - from) / 6);
    const move = now => {
      const progress = Math.max(0, Math.min(1, (now - start) / durationMs));
      const ease = progress * progress * (3 - 2 * progress);
      window.scrollTo(0, from + (end - from) * ease);
      if (progress < 1) scrollFrame = requestAnimationFrame(move);
      else targetY = undefined;
    };
    scrollFrame = requestAnimationFrame(move);
  }

  function seek(ms) {
    time.value = Math.max(0, Math.min(ms, duration));
    audio.value.currentTime = time.value / 1000;
  }
  function stop(delayed = false) {
    cancelAnimationFrame(frame);
    playing.value = false;
    audio.value?.pause();
    persist(true, delayed);
    started = false;
  }
  function update() {
    if (!playing.value) return;
    const ms = Math.round(audio.value.currentTime * 1000);
    if (single.value && ms >= current.value.end) {
      stop();
      seek(current.value.start);
      single.value = false;
      return;
    }
    const before = current.value;
    const previousWord = word.value;
    time.value = Math.min(duration, ms);
    if (before !== current.value || previousWord !== word.value) nextTick(reveal);
    persist();
  }
  function follow() {
    cancelAnimationFrame(frame);
    update();
    if (playing.value) frame = requestAnimationFrame(follow);
  }
  function ended() {
    if (single.value) {
      stop();
      seek(current.value.start);
      single.value = false;
    } else {
      time.value = duration;
      stop();
    }
  }
  async function play(only = false) {
    if (playing.value) stop();
    if (!only) {
      preview.value = null;
      if (time.value >= duration) seek(0);
    } else {
      seek(current.value.start);
    }
    single.value = only;
    failed.value = false;
    audio.value.playbackRate = speed.value;
    try {
      await audio.value.play();
      if (disposed || audio.value.paused) return;
      playing.value = true;
      started = !only;
      if (started) persist(true, true);
      follow();
      nextTick(reveal);
    } catch (error) {
      if (error.name !== 'AbortError') failed.value = true;
    }
  }
  function inspect(line, explain) {
    stop();
    single.value = false;
    preview.value ??= time.value;
    seek(line.start);
    notes.value = explain;
    if (!explain && !translation.value && !pronunciation.value) translation.value = true;
    help.value = true;
    nextTick(reveal);
  }
  function closeHelp() {
    if (preview.value !== null || single.value) {
      stop();
      single.value = false;
      if (preview.value !== null) seek(preview.value);
      preview.value = null;
    }
    help.value = false;
    notes.value = false;
    nextTick(reveal);
  }
  function bookmark() {
    return save({ number: chapter.number, ms: current.value.start });
  }
  function forget() {
    stop();
    return save(null);
  }
  function jump(ms) {
    const resume = playing.value && !single.value;
    stop(true);
    single.value = false;
    preview.value = null;
    started = true;
    seek(ms);
    persist(true, true);
    started = false;
    nextTick(reveal);
    if (resume && time.value < duration) play();
  }
  function setSpeed(rate) {
    speed.value = rate;
    audio.value.playbackRate = rate;
    try { localStorage.setItem('afr:books:speed', String(rate)); } catch {}
  }
  function saveOnExit() {
    persist(true);
    flush();
  }
  function onVisibilityChange() {
    if (document.hidden) saveOnExit();
  }
  onMounted(() => {
    window.addEventListener('wheel', cancelScroll, {passive:true});
    window.addEventListener('touchstart', cancelScroll, {passive:true});
    if (props.resume && mark.value?.number === chapter.number) {
      seek(mark.value.ms);
      nextTick(reveal);
    }
    try {
      const rate = Number(localStorage.getItem('afr:books:speed'));
      if (speeds.includes(rate)) setSpeed(rate);
    } catch {}
    window.addEventListener('pagehide', saveOnExit);
    document.addEventListener('visibilitychange', onVisibilityChange);
  });
  onBeforeUnmount(() => {
    stop();
    disposed = true;
    cancelScroll();
    window.removeEventListener('wheel', cancelScroll);
    window.removeEventListener('touchstart', cancelScroll);
    flush();
    window.removeEventListener('pagehide', saveOnExit);
    document.removeEventListener('visibilitychange', onVisibilityChange);
  });
  return { audio, paper, controls, current, word, time, duration, paragraphs, lines, playing, single, speed, speeds,
    failed, help, translation, pronunciation, notes, play, stop, update, ended, inspect, closeHelp, jump, setSpeed, reveal, bookmark, mark, forget, bookmarkError };
}
