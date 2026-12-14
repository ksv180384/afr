// The same clock drives the fall, the visible countdown and the response sent to Laravel.
export function createRoundClock(duration, now = () => performance.now()) {
  let last = now();
  let elapsed = 0;
  let frozen = 0;
  let paused = false;

  function read() {
    const current = now();
    const delta = paused ? 0 : Math.max(0, current - last);
    last = current;
    const stopped = Math.min(frozen, delta);
    frozen -= stopped;
    elapsed = Math.min(duration, elapsed + delta - stopped);
    return { elapsed, frozen, progress: elapsed / duration };
  }

  return {
    read,
    pause(value) {
      read();
      paused = value;
    },
    freeze() {
      read();
      if (frozen > 0 || elapsed >= duration) return false;
      frozen = 5000;
      return true;
    },
  };
}
