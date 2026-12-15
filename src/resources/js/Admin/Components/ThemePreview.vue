<script setup>
defineProps({ theme: { type: Object, required: true } });
</script>

<template>
  <div class="sample" :class="theme.custom ? null : theme.id" aria-hidden="true"
    :style="{ '--bar': theme.header, '--action': theme.button, '--surface': theme.background }">
    <div class="sample-bar"><i /><i /><i /></div>
    <div class="sample-body">
      <div class="sample-column"><div class="paris" /><i /><b /></div>
      <div class="sample-column"><div class="banner" /><i /><i /><i /></div>
    </div>
  </div>
</template>

<style scoped>
.sample { overflow: hidden; background: var(--surface); height: 9.5rem; border-radius: .65rem; }
.sample-bar { height: 1.9rem; display: flex; align-items: center; gap: .55rem; padding: 0 .75rem; background: var(--bar); }
i, b { display: block; height: .33rem; border-radius: .2rem; background: #d7e3ed; }
.sample-bar i { width: 10%; background: #fff; box-shadow: 0 0 0 1px #1234571c; }
.sample-bar i:first-child { width: 15%; height: .85rem; background: var(--action); }
.sample-body { display: grid; grid-template-columns: 29% 1fr; gap: .4rem; padding: .45rem; }
.sample-column { display: grid; align-content: start; gap: .55rem; padding: .55rem; height: 6.7rem; background: white; border-radius: .3rem; }
.sample-column i:last-child { width: 62%; }
.sample-column b { height: 1.15rem; background: var(--action); }
.paris, .banner { margin: -.55rem -.55rem 0; height: 2.85rem; background: color-mix(in srgb, var(--surface) 36%, white); border-radius: .3rem .3rem 0 0; }
.paris { background: url('@/App/Components/Learning/assets/daily-practice-paris.webp') center / cover; }
.avant-nouvel-an .sample-bar { background: url('../../../css/themes/avant-nouvel-an/bientot.svg') right 6% center / 48% auto no-repeat, var(--bar); }
.avant-nouvel-an .paris { background-image: url('../../../css/themes/avant-nouvel-an/marche.webp'); }
.avant-nouvel-an .banner {
  background: url('../../../css/themes/avant-nouvel-an/poste.webp') left 4% center / auto 90% no-repeat,
              url('../../../css/themes/avant-nouvel-an/cadeaux.webp') right 4% center / auto 90% no-repeat,
              url('../../../css/themes/avant-nouvel-an/flocons.svg') center / 150px auto, #e6f4ff;
}
.nouvel-an .sample-bar { background: url('../../../css/themes/nouvel-an/bonne-annee.svg') right 6% center / auto 70% no-repeat, var(--bar); }
.nouvel-an .paris { background-image: url('../../../css/themes/nouvel-an/minuit.webp'); }
.nouvel-an .banner { background: url('../../../css/themes/nouvel-an/sapin.webp') left top / auto 100% no-repeat, var(--bar); }
</style>
