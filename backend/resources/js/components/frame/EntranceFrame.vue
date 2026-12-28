<script setup>
/*
 * What stands at the door: the letter of the house, written by a current that fills the window and leads to the one thing that is
 * asked. In a small window the current stands above and what is asked rises from the foot.
 *
 *     <EntranceFrame :name="…" :notice="…" :languages="LOCALES" :locale="locale" :label="…" @choose="setLocale"> the form </EntranceFrame>
 *
 * It says no word of its own, because the pages for people from outside stand in it as well and have a dictionary of their own.
 * `about` goes with the house: what the one who came has to know before they type anything.
 *
 * What is asked is laid with these: `asked` round it, `asked__head`, `asked__title`, `asked__who` for whose account it is,
 * `asked__said` for a line with its mark (`asked__said--wrong` where something went wrong), `asked__way` for a quiet way on.
 */
import { ref } from 'vue';
import HouseMark from './HouseMark.vue';
import TheCurrent from './TheCurrent.vue';

defineProps({
    name: { type: String, required: true },
    notice: { type: String, default: null },
    languages: { type: Array, default: () => [] },
    locale: { type: String, default: null },
    /** What the choice of the language is called, for whoever does not see it. */
    label: { type: String, default: null },
    /** `door` for one thing that is asked, `room` for papers with what the house says beside them, `band` where a paper takes the width. */
    look: { type: String, default: 'door' },
});
defineEmits(['choose']);

const pane = ref(null);
</script>

<template>
  <div class="door" :class="`door--${look}`">
    <TheCurrent v-if="look === 'door'" class="door__current" :beside="() => pane" />

    <header class="door__house">
      <HouseMark class="door__mark" size="var(--mark)" />
      <div class="door__said">
        <p class="door__name">{{ name }}</p>
        <p v-if="notice" class="door__notice">{{ notice }}</p>
        <slot name="about" />
      </div>
    </header>

    <div ref="pane" class="door__pane">
      <div class="door__asked"><slot /></div>
      <div v-if="languages.length > 1" class="door__languages" role="group" :aria-label="label">
        <button
          v-for="one in languages" :key="one.key" type="button" class="door__language" :lang="one.key"
          :aria-pressed="locale === one.key ? 'true' : 'false'" @click="$emit('choose', one.key)"
        >{{ one.label }}</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* The whole window is water at night, or the sea by day; what is asked floats on it. */
.door {
    --mark: 26px;
    position: relative;
    isolation: isolate;
    display: grid;
    grid-template-rows: minmax(0, 1fr) auto;
    width: 100%;
    min-height: 100dvh;
    overflow: clip;
    background:
        radial-gradient(90% 70% at 62% 34%, var(--glow), transparent 70%),
        radial-gradient(70% 60% at 0 110%, var(--glow-warm), transparent 72%),
        linear-gradient(180deg, transparent, color-mix(in srgb, var(--teal-b) 14%, transparent));
}
.door__current { z-index: -1; }
.door__house { display: flex; align-items: flex-start; gap: var(--space-3); min-height: 40vh; padding: var(--space-5); }
.door__mark { margin-block-start: var(--space-1); color: var(--text); }
.door__said { display: grid; gap: var(--space-1); min-width: 0; }
.door__said > * { margin: 0; }
.door__name { font-size: var(--type-4); font-weight: 700; line-height: var(--leading-head); }
.door__notice { max-width: 34ch; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.door__pane {
    display: flex;
    flex-direction: column;
    gap: var(--space-5);
    min-width: 0;
    padding: var(--space-6) var(--space-5) max(var(--space-5), env(safe-area-inset-bottom));
    border-radius: var(--corner-tile) var(--corner-tile) 0 0;
    background: linear-gradient(170deg, color-mix(in srgb, var(--tile-a) 92%, transparent), color-mix(in srgb, var(--tile-b) 96%, transparent));
    box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a), var(--tile-shade);
}
.door__languages { display: flex; align-self: center; gap: var(--space-1); }
.door__language {
    min-height: 36px;
    padding: 0 var(--space-3);
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-3);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
}
.door__language:hover { color: var(--text); }
.door__language[aria-pressed='true'] { background: var(--control); color: var(--text); font-weight: 600; }
.door__asked { width: 100%; max-width: 420px; margin: auto; }
/* There is little to fill in here, and it is filled in every day. */
.door__asked :deep(.input) { min-height: 54px; padding-inline: var(--space-4); font-size: var(--type-2); }
.door__asked :deep(.btn--block) { min-height: 54px; font-size: var(--type-2); }

.door__asked :deep(.asked) { display: grid; gap: var(--space-5); }
.door__asked :deep(:is(.asked p, .asked__head p)) { margin: 0; }
.door__asked :deep(.asked__head) { display: grid; gap: var(--space-2); color: var(--text-2); }
.door__asked :deep(.asked__title) { margin: 0; color: var(--text); font-size: var(--type-5); font-weight: 700; line-height: var(--leading-head); overflow-wrap: anywhere; }
.door__asked :deep(.asked__who) { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); color: var(--text-2); overflow-wrap: anywhere; }
.door__asked :deep(.asked__said) { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--control); color: var(--text); font-size: var(--type-1); line-height: var(--leading-body); }
.door__asked :deep(.asked__said > .icon) { height: 1lh; color: var(--watch); }
.door__asked :deep(.asked__said--wrong) { background: color-mix(in srgb, var(--critical) 12%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--critical) 42%, transparent); }
.door__asked :deep(.asked__said--wrong > .icon) { color: var(--critical); }
.door__asked :deep(.asked__quiet) { color: var(--text-3); font-size: var(--type-1); }
.door__asked :deep(.asked__way) {
    display: inline-flex;
    align-items: center;
    justify-self: start;
    min-height: 40px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    text-decoration: underline;
    text-decoration-thickness: 1px;
    text-decoration-color: var(--edge);
    text-underline-offset: 0.3em;
    cursor: pointer;
}
.door__asked :deep(.asked__way:hover) { text-decoration-color: currentColor; }
@media (max-width: 899px) { .door--door .door__mark { display: none; } }

@media (min-width: 900px) {
    .door { grid-template: minmax(0, 1fr) / minmax(0, 1fr) 500px; }
    .door__house { min-height: 0; padding: var(--space-7); }
    .door--door .door__mark { display: none; }
    .door__said { align-content: start; gap: var(--space-2); }
    .door__name { font-size: var(--type-5); }
    .door__notice { font-size: var(--type-2); }
    .door__pane { margin: var(--space-5); padding: var(--space-5); border-radius: var(--corner-tile); }
    .door__asked { max-width: 372px; padding-block: var(--space-5); }
}
/* Papers: the house stays in sight at their side while they are gone through. */
.door--room, .door--band { gap: var(--space-4); padding: var(--space-4); grid-template-rows: auto 1fr; }
.door--room .door__house, .door--band .door__house { min-height: 0; border-radius: var(--corner-tile); background: linear-gradient(170deg, #0f4351, #061d26); color: #effaf9; }
.door--room .door__notice, .door--band .door__notice { color: #b0cbd0; }
.door--room .door__mark, .door--band .door__mark { color: #d2f843; }
.door--room .door__pane, .door--band .door__pane { margin: 0; border-radius: var(--corner-tile); }
.door--room .door__languages, .door--band .door__languages { order: -1; align-self: flex-end; }
.door--room .door__asked, .door--band .door__asked { max-width: none; padding: 0; }
@media (min-width: 900px) {
    .door--room { --mark: 64px; grid-template: minmax(calc(100dvh - 2 * var(--space-4)), auto) / minmax(300px, 1fr) minmax(0, 2.4fr); }
    .door--room .door__house { flex-direction: column; justify-content: space-between; position: sticky; inset-block-start: var(--space-4); max-height: calc(100dvh - 2 * var(--space-4)); padding: var(--space-6); overflow-y: auto; }
    .door--room .door__asked { margin-block: var(--space-2) auto; padding-block-end: var(--space-5); padding-inline: var(--space-3); }
    .door--band { grid-template: auto minmax(0, 1fr) / minmax(0, 1fr); }
    .door--band .door__house { align-items: center; padding: var(--space-4) var(--space-5); }
    .door--band .door__name { font-size: var(--type-3); }
    .door--band .door__asked { margin-block: 0; }
}
@media (pointer: coarse) { .door__asked :deep(.input) { font-size: var(--type-3); } }
</style>
