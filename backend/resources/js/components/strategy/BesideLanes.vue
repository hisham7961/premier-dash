<script setup>
/*
 * Ours beside theirs by the same measures: for each measure a lane for everybody on one scale, ours with the heavy mark. Only the measures in
 * which somebody differs are drawn; what is the same for all is one line, and so is what nobody shows. A party of whom none of the drawn
 * measures is known, and who has no reason of its own beside one, is named once under them and has no hatched lane in each;
 * where all the others then agree, that measure is a line as well.
 *
 *     <BesideLanes :parties="[{ key, name, isOurs, to }]" :measures="[{ key, label, note, values: { [party]: { at: 83, words: '83%' } } }]" />
 *
 * `at` is the figure the mark stands at; a party without one is not known, and its lane is hatched. A measure that is words and no figure has
 * `words` alone and is told as such.
 */
import { computed } from 'vue';
import { formatList } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ parties: { type: Array, required: true }, measures: { type: Array, required: true } });
const { t, locale } = useI18n();
const read = computed(() => props.measures.map((one) => {
    const all = props.parties.map((party) => ({ ...party, ...(one.values[party.key] ?? {}) }));
    const known = all.filter(({ words }) => words !== null && words !== undefined);

    return { ...one, all, known, isSame: known.length === all.length && new Set(known.map(({ words }) => words)).size === 1 };
}));
const differing = computed(() => read.value.filter(({ known, isSame }) => known.length > 0 && !isSame));
const silent = computed(() => (differing.value.length > 1 ? props.parties.filter(({ key }) => differing.value.every(({ all }) => { const lane = all.find((one) => one.key === key); return (lane.words ?? null) === null && !lane.why; })) : []));
const isHeard = ({ key }) => !silent.value.some((party) => party.key === key);
const agree = (one) => silent.value.length > 0 && one.known.length === one.all.filter(isHeard).length && new Set(one.known.map(({ words }) => words)).size === 1;
const agreed = computed(() => differing.value.filter(agree).map(({ label, known }) => `${label} ${known[0].words}`));
const drawn = computed(() => differing.value.filter((one) => !agree(one)).map((one) => {
    const figures = one.known.map(({ at }) => at).filter((at) => at !== null && at !== undefined).map(Number);
    const most = Math.max(...figures, one.most ?? 0);

    return { ...one, all: one.all.filter(isHeard).map((lane) => ({ ...lane, isUnknown: lane.words === null || lane.words === undefined, place: lane.at === null || lane.at === undefined || most <= 0 ? null : `${(Number(lane.at) / most) * 94 + 3}%` })) };
}));
const same = computed(() => read.value.filter(({ isSame }) => isSame).map(({ label, known }) => `${label} (${known[0].words})`));
const unknown = computed(() => read.value.filter(({ known }) => known.length === 0).map(({ label }) => label));
</script>

<template>
  <div class="lanes">
    <div v-if="drawn.length > 0" class="lanes__all">
      <section v-for="one in drawn" :key="one.key">
        <h3>{{ one.label }}</h3><p v-if="one.note">{{ one.note }}</p>
        <ul>
          <li v-for="lane in one.all" :key="lane.key" :class="{ 'is-ours': lane.isOurs, 'is-unknown': lane.isUnknown }">
            <span class="lanes__name"><bdi>{{ lane.name }}</bdi></span>
            <span v-if="lane.place || lane.isUnknown" class="lanes__room" aria-hidden="true"><i v-if="lane.place" :style="{ insetInlineStart: lane.place }" /></span>
            <span class="lanes__says" :class="{ 'lanes__says--wide': !lane.place && !lane.isUnknown }">{{ lane.isUnknown ? isolateFigures(lane.why ?? t('strategy.parts.notKnown')) : isolateFigures(lane.words) }}</span>
          </li>
        </ul>
      </section>
    </div>
    <p v-if="agreed.length > 0" class="lanes__line"><b>{{ t('strategy.parts.compare.agreed') }}:</b> {{ isolateFigures(formatList(agreed, locale)) }}</p>
    <p v-if="silent.length > 0" class="lanes__line">{{ t('strategy.parts.compare.silent', { who: formatList(silent.map(({ name }) => name), locale) }) }}</p>
    <p v-if="same.length > 0" class="lanes__line"><b>{{ t('strategy.parts.compare.same') }}:</b> {{ isolateFigures(formatList(same, locale)) }}</p>
    <p v-if="unknown.length > 0" class="lanes__line">{{ t('strategy.parts.compare.unknown', { what: formatList(unknown, locale) }) }}</p>
  </div>
</template>

<style scoped>
.lanes { display: grid; gap: var(--space-4); min-width: 0; }
.lanes__all { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5) var(--space-6); }
.lanes section { min-width: 0; }
.lanes h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.lanes p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lanes ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.lanes li { display: grid; grid-template-columns: minmax(0, 7rem) minmax(0, 1fr) minmax(0, 7.5rem); align-items: center; gap: var(--space-3); min-block-size: 30px; font-size: var(--type-1); line-height: var(--leading-head); }
.lanes__name { overflow-wrap: anywhere; color: var(--text-2); }
.lanes__room { position: relative; block-size: 6px; border-radius: 3px; background: var(--ring-rest); }
.lanes__room i { position: absolute; inset-block-start: -4px; inline-size: 14px; block-size: 14px; margin-inline-start: -7px; border-radius: 50%; background: var(--sky-hue); box-shadow: 0 0 0 3px var(--tile); }
.is-ours .lanes__name, .is-ours .lanes__says { color: var(--text); font-weight: var(--weight-name); }
.is-ours .lanes__room i { inset-block-start: -12px; inline-size: 12px; block-size: 30px; margin-inline-start: -6px; border-radius: 6px; background: var(--text); }
.is-unknown .lanes__room { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); opacity: 0.6; }
.is-unknown .lanes__says { color: var(--text-3); }
.lanes__says--wide { grid-column: 2 / -1; }
.lanes__line b { font-weight: var(--weight-word); color: var(--text-2); }
@media (max-width: 640px) { .lanes li { grid-template-columns: minmax(0, 5.5rem) minmax(0, 1fr) minmax(0, 6rem); } }
</style>
