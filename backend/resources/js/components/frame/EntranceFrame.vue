<script setup>
/*
 * What stands at the door: whose house this is, in one tile, and beside it the one thing that is asked. In a small window the
 * first becomes a band over the second.
 *
 *     <EntranceFrame :name="…" :notice="…" :languages="LOCALES" :locale="locale" :label="…" @choose="setLocale"> the form </EntranceFrame>
 *
 * It says no word of its own, because the pages for people from outside stand in it as well and have a dictionary of their own.
 * `about` goes with the house: what the one who came has to know before they type anything.
 *
 * What is asked is laid with these: `asked` round it, `asked__head`, `asked__title`, `asked__who` for whose account it is,
 * `asked__said` for a line with its mark (`asked__said--wrong` where something went wrong), `asked__way` for a quiet way on.
 */
import HouseMark from './HouseMark.vue';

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
</script>

<template>
  <div class="door" :class="`door--${look}`">
    <header class="door__house ink">
      <HouseMark class="door__mark" size="var(--mark)" />
      <div class="door__said">
        <p class="door__name">{{ name }}</p>
        <p v-if="notice" class="door__notice">{{ notice }}</p>
        <slot name="about" />
      </div>
    </header>

    <div class="door__pane">
      <div v-if="languages.length > 1" class="door__languages" role="group" :aria-label="label">
        <button
          v-for="one in languages" :key="one.key" type="button" class="door__language" :lang="one.key"
          :aria-pressed="locale === one.key ? 'true' : 'false'" @click="$emit('choose', one.key)"
        >{{ one.label }}</button>
      </div>
      <div class="door__asked"><slot /></div>
    </div>
  </div>
</template>

<style scoped>
.door {
    --mark: 30px;
    display: grid;
    grid-template-rows: auto 1fr;
    gap: var(--space-2);
    width: 100%;
    min-height: 100dvh;
    padding: var(--space-2);
}
.door__house {
    display: flex;
    align-items: center;
    gap: var(--space-4);
    padding: var(--space-4) var(--space-5);
    border-radius: var(--corner-tile);
}
.door__said { display: grid; gap: var(--space-1); min-width: 0; }
.door__said > * { margin: 0; }
.door__name { font-size: var(--type-3); font-weight: 400; line-height: var(--leading-head); }
.door__notice { color: var(--text-2); font-size: var(--type-0); line-height: var(--leading-body); }
.door__pane {
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: var(--space-4) var(--space-5) var(--space-6);
    border-radius: var(--corner-tile);
    background: var(--tile);
}
.door__languages { display: flex; align-self: flex-end; gap: var(--space-1); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--page); }
.door__language {
    min-height: 36px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
}
.door__language:hover { color: var(--text); }
.door__language[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.door__asked { width: 100%; max-width: 420px; margin: var(--space-5) auto auto; }
/* There is little to fill in here, and it is filled in every day. */
.door__asked :deep(.input) { min-height: 52px; padding-inline: var(--space-4); font-size: var(--type-2); }
.door__asked :deep(.btn--block) { min-height: 52px; font-size: var(--type-2); }

.door__asked :deep(.asked) { display: grid; gap: var(--space-5); }
.door__asked :deep(:is(.asked p, .asked__head p)) { margin: 0; }
.door__asked :deep(.asked__head) { display: grid; gap: var(--space-2); color: var(--text-2); }
.door__asked :deep(.asked__title) { margin: 0; color: var(--text); font-size: var(--type-5); font-weight: 400; line-height: var(--leading-head); overflow-wrap: anywhere; }
.door__asked :deep(.asked__who) { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); color: var(--text-2); overflow-wrap: anywhere; }
.door__asked :deep(.asked__said) { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.door__asked :deep(.asked__said > .icon) { height: 1lh; }
.door__asked :deep(.asked__said--wrong) { color: var(--critical); font-size: var(--type-2); }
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

@media (min-width: 900px) {
    .door {
        --mark: clamp(140px, 26vh, 240px);
        grid-template: minmax(0, 1fr) / minmax(0, 7fr) minmax(440px, 5fr);
        padding: var(--space-4);
    }
    .door__house { flex-direction: column; align-items: flex-start; justify-content: space-between; gap: var(--space-6); padding: var(--space-7); }
    .door__said { gap: var(--space-4); }
    .door__name { font-size: clamp(var(--type-6), 5vw, var(--type-7)); font-weight: 300; line-height: var(--leading-head); }
    .door__notice { max-width: 46ch; font-size: var(--type-2); }
    .door__pane { padding: var(--space-5); }
    .door__asked { margin-block: auto; padding-block: var(--space-5) var(--space-8); }
}
/* Papers: the house stays in sight at their side while they are gone through. */
.door--room .door__asked, .door--band .door__asked { max-width: none; }
@media (max-width: 899px) { .door--room .door__house, .door--band .door__house { align-items: flex-start; } }
@media (min-width: 900px) {
    .door--room { --mark: 72px; grid-template: minmax(calc(100dvh - 2 * var(--space-4)), auto) / minmax(300px, 1fr) minmax(0, 2.4fr); }
    .door--room .door__house { position: sticky; inset-block-start: var(--space-4); max-height: calc(100dvh - 2 * var(--space-4)); padding: var(--space-6); overflow-y: auto; }
    .door--room .door__name { font-size: var(--type-5); }
    .door--room .door__asked { margin-block: var(--space-2) auto; padding-block-end: var(--space-5); padding-inline: var(--space-3); }
    .door--band { --mark: 30px; grid-template: auto minmax(0, 1fr) / minmax(0, 1fr); }
    .door--band .door__house { flex-direction: row; align-items: center; justify-content: flex-start; padding: var(--space-4) var(--space-5); }
    .door--band .door__name { font-size: var(--type-3); }
    .door--band .door__asked { margin-block: 0; padding: 0; }
}
@media (pointer: coarse) { .door__asked :deep(.input) { font-size: var(--type-3); } }
</style>
