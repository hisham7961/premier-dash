<script setup>
/*
 * What was noticed while nothing is begun yet: each on the piece that leads, its cause over it, said at the size of a lead, and the act
 * that begins it right under it. At the foot stands the way each of them would go, in outline, for nothing is on it.
 */
import { computed, inject } from 'vue';
import NoughtsBlock from '../blocks/NoughtsBlock.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isKnown } from '../../../lib/enterprise/composition.js';
import { isolateFigures } from '../../figureText.js';
import { calledBy, runs } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({
    /** `{ ideas, figures }`: the table of what was noticed, and the counts of the stages, all of them nought. */
    opening: { type: Object, required: true },
});
const { t, locale } = useI18n();
const { read } = useTiles();
const opens = useOpenable();
/** Of several companies each idea says whose it is. */
const whose = inject('enterprise.whose', null);
const words = (one) => sentenceOf(one?.said ?? one, locale.value) ?? '';
const ideas = computed(() => props.opening.ideas.rows.map(({ key, cells, link }) => ({
    key, says: words(cells.title), cause: words(cells.cause), company: whose?.value ? '' : words(cells.company), begin: words(cells.begin), to: opens(link),
})));
const stages = computed(() => props.opening.figures.tiles.map(read));
</script>

<template>
  <Tile rank="lead" :title="words(opening.ideas.title)" :wide="12">
    <p v-if="opening.ideas.says" class="ideas__about">{{ isolateFigures(words(opening.ideas.says)) }}</p>
    <ul class="ideas" :class="{ 'ideas--one': ideas.length === 1 }">
      <li v-for="idea in ideas" :key="idea.key">
        <p v-if="idea.cause" class="ideas__cause"><span class="sr-only">{{ words(opening.ideas.columns.find(({ key }) => key === 'cause')?.title) }}: </span>{{ idea.cause }}</p>
        <p v-if="idea.company" class="ideas__whose"><bdi>{{ idea.company }}</bdi></p>
        <p class="ideas__says" :dir="runs(idea.says, locale)">{{ isolateFigures(idea.says) }}</p>
        <UiButton v-if="idea.to && idea.begin" variant="primary" :to="idea.to" :aria-label="calledBy(idea.begin, idea.says, locale)">{{ idea.begin }}</UiButton>
      </li>
    </ul>
    <section class="way">
      <h3>{{ words(opening.figures.title) }}</h3>
      <ol class="way__stages" aria-hidden="true"><li v-for="stage in stages" :key="stage.key" :class="{ 'is-unknown': !isKnown(stage.value) }"><b class="num">{{ isKnown(stage.value) ? formatNumber(0, { locale }) : '' }}</b>{{ stage.label }}</li></ol>
      <NoughtsBlock :block="opening.figures" :says="[opening.figures.says]" />
    </section>
  </Tile>
</template>

<style scoped>
.ideas__about { margin: calc(-1 * var(--space-1)) 0 var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ideas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6) var(--space-7); margin: 0; padding: 0; list-style: none; }
.ideas--one { grid-template-columns: minmax(0, 52rem); }
.ideas li { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-3); }
.ideas__cause { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--watch); }
.ideas__whose { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.ideas__says { flex: 1 0 auto; margin: 0; max-inline-size: 100%; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-body); text-wrap: pretty; overflow-wrap: anywhere; }
.way { margin-block-start: var(--space-6); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.way h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.way :deep(.noughts__all) { font-size: var(--type-1); color: var(--text-3); }
/* Rings on a thread: where what is begun will stand, and nothing stands there yet. The sentence under them says the same to whoever hears the page. */
.way__stages { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.way__stages li { position: relative; padding-inline-end: var(--space-2); }
.way__stages b { display: grid; place-items: center; box-sizing: border-box; inline-size: var(--space-6); block-size: var(--space-6); margin-block-end: var(--space-2); font-size: var(--type-1); color: var(--text-3); border: 2px solid var(--control); border-radius: var(--corner-pill); }
.way__stages .is-unknown b { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); }
.way__stages li:not(:last-child)::after { content: ''; position: absolute; inset-block-start: calc(var(--space-6) / 2 - 1px); inset-inline: var(--space-6) 0; block-size: 2px; background: var(--line); }
@media (min-width: 1001px) { .way :deep(.noughts__all) { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
@media (max-width: 1000px) { .way__stages { display: none; } .way h3 { margin-block-end: var(--space-2); } }
@media (max-width: 760px) { .ideas { grid-template-columns: minmax(0, 1fr); } .ideas__says { font-size: var(--type-3); } }
</style>
