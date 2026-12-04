<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { router } from '@inertiajs/vue3';
import AfrCloseBtn from '@/App/Components/Form/AfrCloseBtn.vue';
import AfrWordExerciseDialog from '@/App/Components/Dialog/AfrWordExerciseDialog.vue';
import AfrSidebarSubMenu from './AfrSidebarSubMenu.vue';
import brandMark from './assets/afr-monogram.svg';

defineProps({
  user: { type: Object, default: null },
  menu: { type: Array, required: true },
  subMenu: { type: Array, default: null },
});

const visible = ref(false);
const menuButton = ref(null);
const layer = ref(null);
const closeButton = ref(null);
const selectedWidget = shallowRef(null);
let background;
let desktop;
let stopNavigation;

async function openMenu() {
  visible.value = true;
  await nextTick();
  if (!visible.value) return;
  layer.value?.showPopover?.();
  closeButton.value?.$el.focus({ preventScroll: true });
  background = menuButton.value?.closest('#app:not([inert])');
  if (background) background.inert = true;
}

function closeMenu() {
  if (!visible.value) return;
  visible.value = false;
  if (background) background.inert = false;
  background = null;
  menuButton.value?.focus({ preventScroll: true });
}

function openWidget(widget) {
  closeMenu();
  selectedWidget.value = widget;
}

function trapTab(event) {
  const items = [...event.currentTarget.querySelectorAll('a[href], button:not(:disabled)')]
    .filter(item => item.getClientRects().length);
  const first = items[0];
  const last = items.at(-1);
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last?.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first?.focus();
  }
}

function onBreakpoint(event) {
  if (event.matches) closeMenu();
}

onMounted(() => {
  desktop = window.matchMedia('(min-width: 1024px)');
  desktop.addEventListener('change', onBreakpoint);
  stopNavigation = router.on('navigate', () => {
    closeMenu();
    selectedWidget.value = null;
  });
});

onBeforeUnmount(() => {
  desktop?.removeEventListener('change', onBreakpoint);
  stopNavigation?.();
  closeMenu();
});
</script>

<template>
  <div class="lg:hidden">
    <button ref="menuButton" type="button" class="menu-mini" aria-label="Меню сайта" aria-haspopup="dialog"
      :aria-expanded="visible" aria-controls="site-mobile-menu" @click="openMenu">
      <span class="menu-bars" aria-hidden="true"></span>
    </button>

    <Teleport to="body">
      <Transition name="drawer" @before-leave="el => el.inert = true">
        <div v-if="visible" ref="layer" popover="manual" class="drawer-layer" @click.self="closeMenu">
          <aside id="site-mobile-menu" role="dialog" aria-modal="true" aria-label="Меню сайта"
            @keydown.esc.stop.prevent="closeMenu" @keydown.tab="trapTab">
            <div class="drawer-heading">
              <span class="brand">
                <img :src="brandMark" alt="" width="50" height="38" />
                ApprendreFr
              </span>
              <afr-close-btn ref="closeButton" size="large" aria-label="Закрыть меню" @click="closeMenu" />
            </div>
            <afr-sidebar-sub-menu :menu="menu" :sub-menu="subMenu" :user="user" @open-widget="openWidget" />
          </aside>
        </div>
      </Transition>
    </Teleport>

    <afr-word-exercise-dialog v-if="selectedWidget" :model-value="true" :show-trigger="false"
      :title="selectedWidget.title" :exercise="selectedWidget.exercise" @update:model-value="selectedWidget = null" />
  </div>
</template>

<style scoped>
:global(html:has(.menu-mini[aria-expanded="true"])) { overflow: hidden; }

.menu-mini {
  @apply my-1.5 grid size-11 place-items-center rounded-lg text-sky-950 hover:bg-sky-50
    focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-700;
}
.menu-bars { width: 21px; height: 2px; border-radius: 2px; background: currentColor; box-shadow: 0 -6px currentColor, 0 6px currentColor; }

.drawer-layer { @apply fixed inset-0 z-50 m-0 flex h-auto w-auto justify-end overflow-hidden border-0 bg-slate-950/40 p-0; }
.drawer-layer aside {
  @apply flex min-h-0 flex-col overflow-hidden rounded-l-2xl bg-white text-slate-800 shadow-2xl;
  width: min(23rem, calc(100% - 1.25rem));
  padding: env(safe-area-inset-top, 0px) env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) 0;
}
.drawer-heading {
  @apply flex shrink-0 items-center justify-between gap-2 border-b border-sky-100 px-4 py-2;
  background: linear-gradient(110deg, #eff7fb, #fcfaf6);
}
.brand { @apply flex items-center gap-2.5 text-lg font-bold tracking-tight text-sky-950; }
.drawer-heading :deep(.afr-close-btn) { @apply rounded-lg text-sky-800 hover:bg-sky-100; }

@media (prefers-reduced-motion: no-preference) {
  .drawer-enter-active, .drawer-leave-active { transition: background-color 200ms ease; }
  .drawer-enter-active aside, .drawer-leave-active aside { transition: transform 200ms ease; }
  .drawer-enter-from, .drawer-leave-to { background-color: transparent; }
  .drawer-enter-from aside, .drawer-leave-to aside { transform: translateX(100%); }
}
</style>
