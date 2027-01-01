<script setup>
/*
 * What every office may be told, as books that lie on the shelf of their kind: whole where it is in use, an outline where it still waits for a yes, hatched along
 * its edge where its last day is over. A press opens one beside the shelf.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { COMMON_KINDS, wordOf } from '../../../lib/workforce/memory.js';
import { directionOf, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Records of the server, in the order it gave them. */
    items: { type: Array, required: true },
    /** `[{ key, n, name, isOpen }]`: how many there are of what lies here. */
    counts: { type: Array, required: true },
    /** Where none is in use yet: that sentence. */
    says: { type: String, default: null },
    /** The kind it is narrowed to: the other shelves are not told. */
    kind: { type: String, default: '' },
    grips: { type: Object, default: () => ({}) },
});
/** The one that is read, by its number. */
const chosen = defineModel({ type: Number, default: null });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.common.${key}`, values);
const HUES = { law: 'violet', concept: 'teal', observation: 'azure', template: 'orchid' };
const titleOf = (one) => inLocale(one, 'title', locale.value);
const shelves = computed(() => [...COMMON_KINDS, ...new Set(props.items.map((one) => one.kind).filter((one) => !COMMON_KINDS.includes(one)))]
    .filter((key) => props.kind === '' || key === props.kind)
    .map((key) => ({ key, hue: HUES[key] ?? 'graphite', name: wordOf(t, 'kind', key), books: props.items.filter((one) => one.kind === key) })));
const isOut = ({ state }) => state !== 'approved' && state !== 'proposed';
</script>

<template>
  <Tile rank="lead" :title="word('title')" :grips="grips">
    <div class="shelf">
      <ul class="shelf__counts"><li v-for="one in counts" :key="one.key" :class="{ 'is-open': one.isOpen }"><FigureText :value="one.n" kind="count" /><span><i aria-hidden="true" />{{ one.name }}</span></li></ul>
      <p v-if="says" class="shelf__says">{{ says }}</p>
      <div class="shelf__all" :class="{ 'is-one': shelves.length === 1 }">
        <section v-for="shelf in shelves" :key="shelf.key" :class="[`hue-${shelf.hue}`, { 'is-bare': shelf.books.length === 0 }]" role="group" :aria-label="shelf.name">
          <ul>
            <li v-for="one in shelf.books" :key="one.id">
              <button type="button" :class="{ 'is-open': one.state === 'proposed', 'is-over': one.is_over, 'is-out': isOut(one) }" :aria-pressed="chosen === one.id ? 'true' : 'false'" @click="chosen = one.id">
                <bdi :dir="directionOf(titleOf(one), locale)">{{ isolateFigures(titleOf(one)) }}</bdi>
                <small v-if="one.is_over">{{ isolateFigures(word('over', { day: formatDate(one.valid_until, locale) })) }}</small>
              </button>
            </li>
          </ul>
          <h3><i aria-hidden="true" />{{ shelf.name }}</h3>
        </section>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.shelf { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-6); }
.shelf ul { margin: 0; padding: 0; list-style: none; }
.shelf__counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-7); }
.shelf__counts li { display: grid; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.shelf__counts span:last-child { display: flex; align-items: center; gap: var(--space-2); margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); }
.shelf__counts i { inline-size: 18px; block-size: 10px; box-sizing: border-box; border-radius: var(--corner-mark); background: var(--text); }
.shelf__counts .is-open i { border: 2px dashed var(--text); background: none; }
.shelf__says { max-inline-size: 60ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.shelf__all { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-5); align-items: end; margin-block-start: auto; }
.shelf__all.is-one { grid-template-columns: minmax(0, 1fr); }
.shelf section > ul { display: grid; gap: var(--space-1); padding-block-end: var(--space-1); border-block-end: 3px solid var(--hue); }
.is-one section > ul { grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr)); align-items: end; }
.shelf h3 { display: flex; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
.is-bare > ul { border-color: var(--line) !important; }
.is-bare h3 { color: var(--text-3); }
/* A book lies flat with its name on its back, none quite as long as the one under it. */
.shelf button { position: relative; display: grid; gap: 0; inline-size: 100%; min-block-size: 48px; align-content: center; padding: var(--space-2) var(--space-4) var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-mark); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); text-align: start; overflow-wrap: anywhere; color: var(--on-bone); background: var(--hue-lit); cursor: pointer; transition: translate var(--time-quick); }
.shelf li:nth-child(3n + 2) button { inline-size: 94%; }
.shelf li:nth-child(3n) button { inline-size: 97%; margin-inline-start: 2%; }
.shelf small { font-size: var(--type-0); font-weight: 400; }
.shelf button::after { content: ''; position: absolute; inset-block: 0; inset-inline: auto 8px; inline-size: 3px; background: currentcolor; opacity: 0.35; }
.shelf .is-over::after { inline-size: 12px; opacity: 0.6; background: repeating-linear-gradient(135deg, currentcolor 0 2px, transparent 2px 5px); }
.shelf .is-over { padding-inline-end: var(--space-6); }
.shelf .is-out { color: var(--text); background: var(--up); }
.shelf .is-open { color: var(--text); background: none; outline: 2px dashed var(--hue); outline-offset: -2px; }
.shelf button:hover { translate: calc(4px * var(--way, 1)) 0; }
.shelf button[aria-pressed='true'] { color: var(--on-bone); background: var(--bone); outline: none; }
.shelf button:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
[dir='rtl'] .shelf { --way: -1; }
@media (max-width: 720px) {
    .shelf { gap: var(--space-4); }
    .shelf__counts li { display: flex; align-items: center; gap: var(--space-3); font-size: var(--type-5); }
    .shelf__counts span:last-child { margin: 0; }
    .shelf__all { grid-template-columns: minmax(0, 1fr); }
    .shelf__all:not(.is-one) .is-bare { display: none; }
}
</style>
