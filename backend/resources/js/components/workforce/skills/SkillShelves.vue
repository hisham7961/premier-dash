<script setup>
/*
 * The whole library on its shelves: a skill is a book, and the more of the office have it the taller it stands. One that nobody has yet
 * is an empty cover, one that is not to be used now is amber. Pressing a shelf leaves that one in the list under it.
 */
import { computed } from 'vue';
import Piece from '../../layout/Piece.vue';
import FigureText from '../../ui/FigureText.vue';
import { byShelf, standingOf } from '../../../lib/workforce/skills.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The skills of `GET /skills`, unnarrowed. */
    skills: { type: Array, required: true },
    chosen: { type: String, default: '' },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['choose']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.${key}`, values);
const TALLEST = 6;
const lookOf = (one) => (standingOf(one) !== 'ready' ? 'held-up' : one.held_by === 0 ? 'empty' : 'held');
const shelves = computed(() => byShelf(props.skills).map(({ key, skills }) => ({
    key, name: word(`shelves.${key}`), count: skills.length,
    says: word('list.shelf', { shelf: word(`shelves.${key}`), n: formatNumber(skills.length, { locale: locale.value }) }),
    books: [...skills].sort((a, b) => b.held_by - a.held_by).map((one) => ({ key: one.key, look: lookOf(one), tall: 30 + (Math.min(one.held_by, TALLEST) / TALLEST) * 34 })),
})));
const KEY = [['held', 'list.held'], ['empty', 'list.nobody'], ['held-up', 'list.inWay']];
</script>

<template>
  <Piece class="library" hue="ink" :grips="grips">
    <ul class="library__shelves">
      <li v-for="shelf in shelves" :key="shelf.key">
        <button type="button" class="shelf" :aria-pressed="chosen === shelf.key" @click="emit('choose', chosen === shelf.key ? '' : shelf.key)">
          <span class="shelf__books" aria-hidden="true"><i v-for="book in shelf.books" :key="book.key" :class="book.look" :style="{ blockSize: `${book.tall}px` }" /></span>
          <span class="sr-only">{{ shelf.says }}</span>
          <span class="shelf__name" aria-hidden="true">{{ shelf.name }}</span><span class="shelf__count" aria-hidden="true"><FigureText :value="shelf.count" kind="count" /></span>
        </button>
      </li>
    </ul>
    <ul class="library__key"><li v-for="[look, said] in KEY" :key="look"><i :class="look" aria-hidden="true" />{{ word(said) }}</li></ul>
  </Piece>
</template>

<style scoped>
.library { container-type: inline-size; display: grid; align-content: space-between; gap: var(--space-4); padding: var(--space-5); line-height: var(--leading-body); }
.library ul { margin: 0; padding: 0; list-style: none; }
.library__shelves { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-6); }
.shelf { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); align-items: baseline; inline-size: 100%; padding: 0; border: 0; border-radius: var(--corner-inner); background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.shelf__books { grid-column: 1 / -1; display: flex; align-items: flex-end; gap: var(--space-1); block-size: 72px; padding-inline: var(--space-1); border-block-end: 5px solid var(--rest-lit); border-radius: 0 0 var(--corner-mark) var(--corner-mark); transition: border-color var(--time-quick) var(--spring); }
.library i { flex: 0 1 15px; border-radius: var(--corner-mark) var(--corner-mark) var(--corner-mark) var(--corner-mark); background: var(--sky); }
.library i.empty { background: none; box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.library i.held-up { background: var(--amber); }
.shelf__name { padding-block-start: var(--space-1); font-size: var(--type-2); }
.shelf__count { font-size: var(--type-4); font-weight: var(--weight-lead); }
.shelf:is(:hover, :focus-visible, [aria-pressed='true']) .shelf__books { border-color: var(--text); }
.shelf[aria-pressed='true'] .shelf__name { font-weight: var(--weight-lead); }
.library__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-0); color: var(--text-3); }
.library__key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.library__key i { inline-size: 10px; block-size: 15px; flex: none; }
@container (max-width: 460px) { .library__shelves { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); } }
</style>
