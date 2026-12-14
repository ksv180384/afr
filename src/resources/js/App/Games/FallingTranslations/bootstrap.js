import Phaser from 'phaser';

// Vue owns the accessible answer buttons. Phaser drives their motion and the
// particles on a transparent layer, using the same coordinates on resize.
export function mountFallingTranslations(host, onFrame) {
  const effects = new Phaser.Scene('falling-translations');
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  let start;
  const ready = new Promise(resolve => { start = resolve; });

  effects.create = () => {
    const brush = effects.make.graphics({ add: false });
    brush.fillStyle(0xffffff).fillCircle(8, 8, 8);
    brush.generateTexture('spark', 16, 16);
    brush.destroy();
    start();
  };
  effects.update = () => onFrame();

  const game = new Phaser.Game({
    type: Phaser.CANVAS,
    parent: host,
    transparent: true,
    banner: false,
    input: { keyboard: false, mouse: false, touch: false, gamepad: false },
    audio: { noAudio: true },
    scale: { mode: Phaser.Scale.RESIZE, width: '100%', height: '100%' },
    scene: effects,
  });

  function burst(element, correct) {
    if (!element || reduced.matches) return;
    const rect = element.getBoundingClientRect();
    const origin = host.getBoundingClientRect();
    const particles = effects.add.particles(
      rect.left + rect.width / 2 - origin.left,
      rect.top + rect.height / 2 - origin.top,
      'spark',
      {
        emitting: false,
        tint: correct ? [0xffffa0, 0xffffff, 0x94ffb7] : [0xffafad, 0xff6271],
        speed: { min: 70, max: 215 },
        gravityY: 210,
        lifespan: { min: 320, max: 680 },
        scale: { start: 0.6, end: 0 },
        alpha: { start: 0.95, end: 0 },
      },
    );
    particles.once('complete', () => particles.destroy());
    particles.explode(correct ? 30 : 12);
  }

  return { ready, burst, destroy: () => game.destroy(true) };
}
