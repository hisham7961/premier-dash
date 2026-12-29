<script setup>
/*
 * Two documents between companies of a group, face to face: what one says was sold and the other says was bought. The two amounts lie one
 * over the other on one scale, so that what they do not agree on is seen as the hatched end of the shorter one. Under them
 * stand what is to be seen before it is decided and the decision with what follows from it, and then each thing the two say beside its
 * counterpart.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import OpenableName from '../OpenableName.vue';
import StatusChip from '../StatusChip.vue';
import Tile from '../layout/Tile.vue';
import TileGrid from '../layout/TileGrid.vue';
import UiIcon from '../UiIcon.vue';
import { isolateFigures } from '../figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { isOpen, MATCH_TONES, said } from '../../lib/consolidation.js';
import { formatDate } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    match: { type: Object, required: true },
    /** Whether the reader decides here. The acts themselves come in the slot `acts`. */
    decides: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`consolidation.matches.${key}`, params);

const sides = computed(() => {
    const { sold, bought, difference } = props.match;
    // Without a difference the two are not in one currency, and no length may compare them.
    const size = (one) => (difference && one && isAvailable(one.untaxed) ? Math.abs(Number(one.untaxed.value)) : null);
    const most = Math.max(size(sold) ?? 0, size(bought) ?? 0);

    return [['sold', 'azure', sold], ['bought', 'violet', bought]].map(([key, hue, one]) => ({
        key, hue, one, name: word(key), wide: size(one) === null || most === 0 ? null : (size(one) / most) * 100,
    }));
});
const isSame = computed(() => isAvailable(props.match.difference) && Number(props.match.difference.value) === 0);
/** What both say of a thing, a line each; a line neither has is not drawn. */
const lines = computed(() => [
    ['kind', (one) => said(one.kind, locale.value)],
    ['company', (one) => one.company?.name],
    ['contactIs', (one) => one.partner],
    ['on', (one) => formatDate(one.on, locale.value)],
    ['referenceIs', (one) => one.reference],
].map(([key, of]) => ({ key, name: word(key), both: sides.value.map(({ key: side, one }) => ({ side, says: one ? of(one) ?? null : null })) }))
    .filter(({ both }) => both.some(({ says }) => says !== null)));
</script>

<template>
  <TileGrid>
    <Tile rank="lead" :wide="12" :title="word('difference')">
      <template #acts><StatusChip v-if="match.state.code !== 'candidate'" :tone="MATCH_TONES[match.state.code]" :label="said(match.state, locale)" /></template>
      <p class="match__gap big">
        <template v-if="isSame">{{ word('same') }}</template>
        <AmountCell v-else-if="match.difference" :metric="match.difference" signed />
        <template v-else>{{ word('noDifference') }}</template>
      </p>
      <div class="match__bars">
        <div v-for="side in sides" :key="side.key" class="match__side" :style="{ '--ground': `var(--${side.hue}-fill)`, '--over': `var(--${side.hue}-on)` }">
          <p class="match__who"><span>{{ side.name }}</span> <template v-if="side.one"><OpenableName :to="{ name: 'invoice', params: { id: side.one.id } }"><bdi>{{ side.one.name ?? word('noNumber') }}</bdi></OpenableName></template></p>
          <div v-if="side.one" class="match__bed" :class="{ 'match__bed--whole': side.wide === null }"><span class="match__bar" :style="{ inlineSize: side.wide === null ? null : `${Math.max(side.wide, 34)}%` }"><AmountCell :metric="side.one.untaxed" /></span></div>
          <p v-else class="match__closed">{{ t('consolidation.notYours') }}</p>
        </div>
      </div>
      <p class="match__tax">{{ t('consolidation.alone.amount') }}</p>
      <ul v-if="match.remarks.length > 0" class="match__remarks">
        <li v-for="remark in match.remarks" :key="remark.code" :class="{ 'is-open': isOpen(remark, match) }"><UiIcon :name="isOpen(remark, match) ? 'alert' : 'info'" :size="16" />{{ said(remark, locale) }}</li>
      </ul>
      <template v-if="decides" #foot>
        <div class="match__acts"><p v-if="match.state.code === 'candidate' && match.digest">{{ word('ifVerified') }}</p><slot name="acts" /></div>
      </template>
    </Tile>

    <Tile :wide="12" :title="word('basis')" :period="said(match.basis, locale)">
      <table class="match__lines">
        <thead class="sr-only"><tr><td /><th v-for="side in sides" :key="side.key" scope="col">{{ side.name }}</th></tr></thead>
        <tbody>
          <tr v-for="line in lines" :key="line.key">
            <th scope="row">{{ line.name }}</th>
            <td v-for="one in line.both" :key="one.side"><bdi v-if="one.says">{{ one.says }}</bdi><span v-else class="match__none">–<span class="sr-only">{{ t('metric.unavailable') }}</span></span></td>
          </tr>
        </tbody>
      </table>
      <div v-if="match.decided_by" class="match__said">
        <p>{{ isolateFigures(word('decidedBy', { name: asWritten(match.decided_by), on: formatDate(match.decided_at, locale) })) }}</p>
        <blockquote v-if="match.decision_note"><bdi>{{ match.decision_note }}</bdi></blockquote>
      </div>
    </Tile>
  </TileGrid>
</template>

<style scoped>
.match__gap { margin: 0 0 var(--space-5); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.match__bars { display: grid; gap: var(--space-4); }
.match__who { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); margin: 0 0 var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.match__who :deep(a) { color: var(--text); font-weight: var(--weight-word); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.match__bed { overflow: hidden; border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--critical) 0 3px, transparent 3px 9px), var(--up); }
.match__bed--whole { background: none; }
.match__bar { display: flex; align-items: center; min-block-size: 64px; padding-inline: var(--space-4); border-radius: var(--corner-inner); background: var(--ground); color: var(--over); font-size: var(--type-4); font-weight: var(--weight-figure); box-shadow: 0 0 0 3px var(--tile); }
.match__bed--whole .match__bar { box-shadow: none; }
.match__bar { --text: var(--over); --text-2: var(--over); --text-3: color-mix(in srgb, var(--over) 82%, transparent); }
.match__gap:not(:has(.num)) { line-height: var(--leading-head); }
.match__tax, .match__closed { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-3); }
.match__remarks { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.match__remarks li { display: flex; align-items: baseline; gap: var(--space-2); color: var(--text-2); }
.match__remarks svg { flex: none; align-self: center; }
.match__remarks .is-open { color: var(--text); font-weight: var(--weight-word); }
.match__remarks .is-open svg { color: var(--watch); }
.match__lines { inline-size: 100%; border-collapse: collapse; table-layout: fixed; font-size: var(--type-1); }
.match__lines th { inline-size: 22%; padding: var(--space-3) 0; font-weight: var(--weight-text); text-align: start; color: var(--text-3); }
.match__lines td { padding: var(--space-3) 0 var(--space-3) var(--space-3); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.match__lines tr + tr > * { border-block-start: 1px solid var(--line); }
.match__none { color: var(--text-3); }
.match__said { margin-block-start: var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.match__said p, .match__said blockquote { margin: 0; }
.match__said blockquote { margin-block-start: var(--space-1); color: var(--text); font-size: var(--type-2); }
.match__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.match__acts p { flex: 1 1 14rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) {
    .match__lines tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--space-3); padding-block: var(--space-2); }
    .match__lines tr + tr { border-block-start: 1px solid var(--line); }
    .match__lines tr > * { inline-size: auto; padding: 0 !important; border: 0 !important; }
    .match__lines th { grid-column: 1 / -1; }
}
</style>
