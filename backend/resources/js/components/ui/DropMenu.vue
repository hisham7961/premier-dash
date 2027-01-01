<script setup>
/*
 * A button and what it opens beneath it: the rest of a row, the acts on a record, the person and their settings.
 *
 *     <DropMenu :label="t('nav.more')"><template #opener>…</template> … links and buttons … </DropMenu>
 *
 * It opens with the first choice in hand, the arrows go through them, and Escape gives the keyboard back to the button.
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    /** Said of the button where its own words do not say it. */
    label: { type: String, default: null },
    /** The place that says more of the button to whoever hears it. */
    describedBy: { type: String, default: null },
    /** The look of the button: `quiet` is a word, `round` a mark by itself, `chosen` the place somebody is in. */
    look: { type: String, default: 'quiet' },
    /** The side of the button the panel begins at: `start` or `end`. */
    side: { type: String, default: 'end' },
});

const root = ref(null);
const panel = ref(null);
const open = ref(false);

const choices = () => [...panel.value?.querySelectorAll('a[href], button:not([disabled]), input') ?? []];

/** How far the panel is moved so that it stands in the window as a whole. */
const moved = ref(0);
function keepInWindow() {
    const [box, wide] = [root.value?.getBoundingClientRect?.(), panel.value?.offsetWidth ?? 0];
    if (!box || wide === 0) return;
    const endsWithButton = (props.side === 'end') !== (document.documentElement.dir === 'rtl');
    const left = endsWithButton ? box.right - wide : box.left;
    const room = document.documentElement.clientWidth - 12 - wide;
    moved.value = Math.max(12, Math.min(left, room)) - left;
}

async function toggle() {
    open.value = !open.value;
    if (!open.value) return;
    await nextTick();
    keepInWindow();
    choices()[0]?.focus?.({ preventScroll: true });
}

function close({ back = false } = {}) {
    // A line of it that was pressed goes with it, so the keyboard returns to the button, and a window opened by that line leads back there.
    const leads = back || Boolean(panel.value?.contains(document.activeElement));
    open.value = false;
    if (leads) root.value?.querySelector('button')?.focus();
}

function onKeydown(event) {
    if (!open.value) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        close({ back: true });
    } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && event.target?.type !== 'radio') {
        const all = choices();
        if (all.length === 0) return;
        event.preventDefault();
        all[(all.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1) + all.length) % all.length].focus();
    }
}

const isBeside = ({ target }) => open.value && root.value && !root.value.contains(target);
const pressed = (event) => { if (isBeside(event)) close(); };
const focused = (event) => { if (isBeside(event)) close(); };

onMounted(() => {
    document.addEventListener('pointerdown', pressed);
    document.addEventListener('focusin', focused);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', pressed);
    document.removeEventListener('focusin', focused);
});

defineExpose({ close });
</script>

<template>
  <span ref="root" class="drop" @keydown="onKeydown">
    <button type="button" class="drop__opener" :class="`drop__opener--${look}`" :aria-expanded="open" :aria-label="label ?? undefined" :aria-describedby="describedBy ?? undefined" :title="look === 'round' ? label : null" @click="toggle"><slot name="opener" :open="open" /></button>
    <Transition name="opens">
      <span v-if="open" ref="panel" data-passes class="drop__panel" :class="`drop__panel--${side}`" :style="{ translate: `${moved}px` }"><slot :close="close" /></span>
    </Transition>
  </span>
</template>

<style scoped>
.drop { position: relative; display: inline-flex; }
.drop__opener {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-1);
    min-height: 40px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: transparent;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    white-space: nowrap;
    cursor: pointer;
    transition: color var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring);
}
.drop__opener:hover { color: var(--text); }
.drop__opener[aria-expanded='true'] { background: var(--up); color: var(--text); }
.drop__opener--chosen, .drop__opener--chosen:is(:hover, [aria-expanded='true']) { min-width: 0; max-width: 100%; background: var(--bone); color: var(--on-bone); }
.drop__opener--round { width: 48px; height: 48px; padding: 0; background: var(--tile); color: var(--text); }
.drop__opener--round:hover { background: var(--bone); color: var(--on-bone); }
.drop__panel {
    position: absolute;
    inset-block-start: calc(100% + var(--space-2));
    z-index: 60;
    display: grid;
    min-width: 220px;
    max-width: min(340px, calc(100vw - var(--space-6)));
    max-height: min(70vh, 560px);
    overflow-y: auto;
    padding: var(--space-2);
    border-radius: var(--corner-tile);
    background: var(--float);
    box-shadow: inset 0 0 0 1px var(--lit-b, transparent), inset 0 1px 0 var(--lit-a, transparent), var(--e3);
    color: var(--text);
}
.drop__panel--end { inset-inline-end: 0; }
.drop__panel--start { inset-inline-start: 0; }
.drop__panel :slotted(:is(a, button)) {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    min-height: 44px;
    padding: var(--space-2) var(--space-4);
    border: 0;
    border-radius: var(--corner-inner);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    text-decoration: none;
    cursor: pointer;
}
.drop__panel :slotted(:is(a, button):hover) { background: var(--control); }
.drop__panel :slotted([aria-current='page']) { background: var(--bone); color: var(--on-bone); }
</style>
