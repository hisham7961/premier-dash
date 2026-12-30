<script setup>
/*
 * The way of one sale or one payment, a stage for each kind of record on a thread: what is tied hangs on a whole thread, what is only asked on
 * a broken one, and where nothing has been seen the way ends in an open ring. Of many records at one stage the first stand and the rest fold.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import OpenableLink from '../../legal/OpenableLink.vue';
import ViewFigure from '../ViewFigure.vue';
import { entityOf, wayOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    levels: { type: Array, required: true },
    /** The record the page was opened with: it is marked and leads nowhere. */
    start: { type: Object, required: true },
    /** Records that may belong to the way and wait for an answer. */
    asked: { type: Array, default: () => [] },
    /** What is said at the end of a way that has not come to an end. */
    ends: { type: String, default: null },
});
const { t, locale } = useI18n();
const route = useRoute();
const HUES = { order: 'violet', charge: 'azure', payout: 'teal', movement: 'azure', refund: 'coral', dispute: 'coral', parcel: 'amber', return: 'amber' };
const SHOWN = 3;
const isHere = (side) => side.key === props.start.key && side.origin === props.start.origin && side.kind.key === props.start.kind.key;
const station = (sides, count, more) => ({ kind: sentenceOf(sides[0].kind.title, locale.value), hue: HUES[sides[0].kind.key] ?? 'sky', count, beyond: Math.max(0, count - sides.length), ...more,
    isHere: sides.some(isHere), first: sides.slice(0, SHOWN), rest: sides.slice(SHOWN) });
const stations = computed(() => [
    ...props.levels.filter(({ sides }) => sides.length > 0).map((level) => station(level.sides, level.count, { key: String(level.key) })),
    ...props.asked.map((side) => station([side], 1, { key: `asked${side.origin}${side.key}`, isAsked: true })),
]);
</script>

<template>
  <ol class="way" :style="{ '--stations': stations.length + (ends ? 1 : 0) }">
    <li v-for="one in stations" :key="one.key" class="way__one" :class="[`hue-${one.hue}`, { 'is-asked': one.isAsked, 'is-here': one.isHere }]">
      <span class="way__mark" aria-hidden="true" />
      <h3 class="way__kind">{{ one.kind }}<span v-if="one.count > 1" class="num">{{ one.count }}</span><span v-if="one.isAsked">{{ t('enterprise.ties.askedHere') }}</span></h3>
      <template v-for="(sides, i) in [one.first, one.rest]" :key="i">
        <component :is="i === 0 ? 'div' : 'details'" v-if="sides.length > 0" class="way__sides">
          <summary v-if="i === 1">{{ t('enterprise.ties.showMore', { n: sides.length }) }}</summary>
          <div v-for="side in sides" :key="`${side.origin}${side.key}`" class="way__side">
            <OpenableLink v-if="!isHere(side) && wayOf(side)" class="way__name" :to="wayOf(side, entityOf(route))"><bdi>{{ side.name }}</bdi></OpenableLink>
            <bdi v-else-if="side.name" class="way__name">{{ side.name }}</bdi>
            <span v-if="side.hidden || side.gone" class="way__quiet">{{ t(side.hidden ? 'enterprise.ties.hidden' : 'enterprise.ties.gone') }}</span>
            <strong v-if="side.amount"><ViewFigure :metric="side.amount" /></strong>
            <bdi v-if="side.place" class="way__quiet">{{ side.place }}</bdi>
            <time v-if="side.day" class="way__quiet" :datetime="side.day">{{ formatDate(side.day, locale) }}</time>
          </div>
        </component>
      </template>
      <p v-if="one.beyond > 0" class="way__quiet">{{ t('enterprise.ties.andMore', { n: one.beyond }) }}</p>
    </li>
    <li v-if="ends" class="way__one is-asked is-end"><span class="way__mark" aria-hidden="true" /><p class="way__kind">{{ ends }}</p></li>
  </ol>
</template>

<style scoped>
.way { display: grid; grid-template-columns: repeat(var(--stations), minmax(0, 1fr)); gap: var(--space-6) 0; margin: var(--space-6) 0 0; padding: 0; list-style: none; }
.way__one { position: relative; display: grid; align-content: start; gap: var(--space-2); min-width: 0; padding-inline-end: var(--space-4); }
.way__mark { display: block; inline-size: 28px; block-size: 28px; margin-block-end: var(--space-2); border-radius: 50%; background: var(--hue); }
.is-here > .way__mark { box-shadow: 0 0 0 2px var(--text); }
.is-asked > .way__mark { border: 2px dashed var(--text-2); background: none; }
/* The thread that leads here from the stage before: whole where it is tied, broken where it is only asked. */
.way__one + .way__one::before { content: ''; position: absolute; inset-block-start: 12px; inset-inline-start: calc(-100% + 28px + var(--space-2)); inline-size: calc(100% - 28px - var(--space-4)); border-block-start: 4px solid var(--hue); }
.way__one + .is-asked::before { border-block-start: 2px dashed var(--text-2); inset-block-start: 13px; }
.way__kind { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.way__kind span { font-weight: var(--weight-text); color: var(--text-2); }
.way__sides { display: grid; gap: var(--space-4); min-width: 0; }
.way__sides summary { min-block-size: 32px; font-size: var(--type-1); font-weight: var(--weight-name); cursor: pointer; }
.way__sides .way__side + .way__side { margin-block-start: 0; }
details.way__sides[open] { display: grid; gap: var(--space-4); }
.way__side { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; line-height: var(--leading-body); }
.way__side strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.way__name { overflow-wrap: anywhere; font-weight: var(--weight-word); }
a.way__name { text-decoration-line: underline; text-underline-offset: 4px; }
.way__quiet { margin: 0; font-size: var(--type-1); color: var(--text-2); }
/* Beside a taller neighbour the way stands in the middle of its piece. */
@media (min-width: 901px) { .way { margin-block: auto; padding-block: var(--space-6) var(--space-4); } }
@media (max-width: 900px) {
    .way { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .way__one { padding-inline-start: var(--space-7); padding-block-end: var(--space-6); }
    .way__one:last-child { padding-block-end: 0; }
    .way__mark { position: absolute; inset-block-start: 0; inset-inline-start: 0; margin: 0; }
    .way__one + .way__one::before { display: none; }
    .way__one:not(:last-child)::after { content: ''; position: absolute; inset-block: calc(28px + var(--space-1)) var(--space-1); inset-inline-start: 12px; border-inline-start: 4px solid var(--hue); }
    .way__one:has(+ .is-asked)::after { inset-inline-start: 13px; border-inline-start: 2px dashed var(--text-2); }
}
</style>
