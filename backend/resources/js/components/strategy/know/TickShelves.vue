<script setup>
/*
 * Many small things that lie together by what they are: a shelf for each kind with its number, and on it the things as names with one quiet
 * line. Where something waits for a word it is ticked by itself or with its whole shelf.
 *
 *     <TickShelves :shelves="[{ key, name, note?, rows: [{ id, name, about, to, over?, isWaiting }] }]" :choose="word('choose')" :chosen :may="mayDecide" @tick="tick">
 *         <template #after="{ row }">…</template>
 *     </TickShelves>
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    shelves: { type: Array, required: true },
    chosen: { type: Array, default: () => [] },
    /** Whether they wait here for a word of the reader. */
    may: { type: Boolean, default: false },
    /** The word before the name of what a tick chooses. */
    choose: { type: String, required: true },
});
const emit = defineEmits(['tick']);
const { locale } = useI18n();
/** A name put together of several, each in its own script, runs with the page; any other by its own letters. */
const dir = computed(() => (locale.value === 'ar' ? 'rtl' : 'ltr'));
const waiting = (shelf) => (props.may ? shelf.rows.filter(({ isWaiting }) => isWaiting) : []);
const isWhole = (shelf) => waiting(shelf).every(({ id }) => props.chosen.includes(id));
const tickAll = (shelf, on) => waiting(shelf).forEach(({ id }) => { if (props.chosen.includes(id) !== on) emit('tick', id, on); });
</script>

<template>
  <div class="shelves">
    <section v-for="shelf in shelves" :key="shelf.key">
      <div class="shelves__head">
        <h3>
          <label v-if="waiting(shelf).length > 0"><input type="checkbox" class="tick" :aria-label="`${choose}: ${shelf.name}`" :checked="isWhole(shelf)" @change="tickAll(shelf, $event.target.checked)" /><bdi>{{ shelf.name }}</bdi></label>
          <bdi v-else>{{ shelf.name }}</bdi>
          <span class="num">{{ formatNumber(shelf.rows.length, { locale }) }}</span>
        </h3>
        <p v-if="shelf.note">{{ isolateFigures(shelf.note) }}</p>
      </div>
      <ul>
        <li v-for="row in shelf.rows" :key="row.id" :class="{ 'is-long': row.name.length > 120 || row.about?.length > 160 }">
          <input v-if="may && row.isWaiting" type="checkbox" class="tick" :aria-label="`${choose}: ${row.name}`" :checked="chosen.includes(row.id)" @change="$emit('tick', row.id, $event.target.checked)" />
          <div>
            <RouterLink :to="row.to"><small v-if="row.over">{{ row.over }}</small><b><bdi :dir="row.name.includes('\u2068') ? dir : null">{{ row.name }}</bdi></b><span v-if="row.about">{{ isolateFigures(row.about) }}</span></RouterLink>
            <slot name="after" :row="row" />
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.shelves { display: grid; gap: var(--space-5); min-width: 0; }
.shelves section { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); gap: var(--space-3) var(--space-5); min-width: 0; }
.shelves__head { display: grid; align-content: start; gap: var(--space-1); }
.shelves__head p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.shelves h3 { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.shelves h3 label { display: flex; align-items: center; gap: var(--space-2); min-width: 0; cursor: pointer; }
.shelves h3 .num { white-space: nowrap; color: var(--text-3); font-weight: var(--weight-text); }
.shelves ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.shelves li { display: flex; align-items: start; gap: var(--space-2); min-width: 0; }
.shelves li.is-long { grid-column: 1 / -1; }
.shelves li > div { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.shelves a { display: grid; gap: var(--space-1); min-width: 0; color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.shelves a small { font-size: inherit; color: var(--text-2); }
.shelves a b { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.shelves .is-long b { font-weight: var(--weight-word); line-height: var(--leading-body); }
.shelves a:hover b, .shelves a:focus-visible b { text-decoration: underline; }
.shelves a span { color: var(--text-3); line-height: var(--leading-body); overflow-wrap: anywhere; }
.tick { flex: none; inline-size: 18px; block-size: 18px; margin: 0; accent-color: var(--bone); }
@media (max-width: 640px) { .shelves section { grid-template-columns: minmax(0, 1fr); } }
@media (pointer: coarse) { .tick { inline-size: 24px; block-size: 24px; } .shelves li { min-block-size: 44px; } }
</style>
