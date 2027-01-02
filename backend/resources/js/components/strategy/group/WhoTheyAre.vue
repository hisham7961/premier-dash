<script setup>
/*
 * Who each company is, on the countries they are in: a bead where it sells, a ring where it means to go, so that two beads under one another are
 * a place where they meet. Of a company whose profile holds nothing the thread says what is missing, and leads to where it is written.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `companies` of the overview, as the server sends them. */
    companies: { type: Array, required: true },
    called: { type: Function, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.group.lines.${key}`, values);
const stand = (key, values) => t(`strategy.group.stand.${key}`, values);

const inPlace = (one, code) => ((one.places?.countries ?? []).includes(code) ? 'sells' : (one.places?.planned_countries ?? []).includes(code) ? 'plans' : null);
/** Where most of them are first; a country two of them share stands before one that is of a single company. */
const countries = computed(() => {
    const codes = [...new Set(props.companies.flatMap(({ places }) => [...(places?.countries ?? []), ...(places?.planned_countries ?? [])]))];
    const weight = (code) => props.companies.reduce((sum, one) => sum + ({ sells: 2, plans: 1 }[inPlace(one, code)] ?? 0), 0);

    return codes.sort((one, other) => weight(other) - weight(one)).map((code) => ({ code, name: countryName(code, locale.value), isShared: props.companies.filter((one) => inPlace(one, code) !== null).length > 1 }));
});
const names = (list) => (list?.length > 0 ? formatList(list.map((one) => inLocale(one, 'name', locale.value)), locale.value) : null);
/** The section a gap is about, where all the server says of it is that nothing stands there. */
const sectionOf = (gap) => (gap.kind === 'missing' ? /[«“"]([^»”"]+)[»”"]/.exec(sentenceOf(gap.said, locale.value) ?? '')?.[1] ?? null : null);
const unseen = (one) => (one.places?.withheld?.length > 0 ? word('notKnown') : null);
const rows = computed(() => props.companies.map((one) => {
    const gaps = one.planning?.state !== 'ready' ? one.planning?.gaps ?? [] : [];
    const isSilent = !(one.places?.countries?.length > 0) && !(one.places?.planned_countries?.length > 0);
    const isWhole = one.places?.is_known && !(one.places.withheld?.length > 0);

    return {
        id: one.id, name: props.called(one.id), isPlanned: one.is_planned, isSilent,
        /** Without a profile nobody can say that a company has no market, only that none is written down. */
        silent: isSilent ? stand(isWhole ? 'noPlaceWritten' : 'noPlaceKnown') : null,
        /** Where part of the profile is kept from this reader, what is not there is not known and not none. */
        is: [
            ['activities', names(one.places?.activities) ?? unseen(one)], ['models', names(one.places?.models) ?? unseen(one)],
            ['planned', !isSilent && !(one.places?.planned_countries?.length > 0) ? unseen(one) : null],
        ].filter(([, said]) => said).map(([key, said]) => ({ key, label: word(key), said })),
        books: one.books ? sentenceOf(one.books.why_not_read, locale.value) ?? sentenceOf(one.books.why_not_added, locale.value) ?? word('booksIn', { currency: one.books.currency }) : null,
        places: countries.value.map((country) => ({ ...country, as: inPlace(one, country.code) })),
        missing: gaps.map(sectionOf).filter(Boolean), gaps: gaps.filter((gap) => sectionOf(gap) === null).map(({ said }) => said),
        isReady: one.is_planned && one.planning?.state === 'ready',
        notes: [sentenceOf(one.standing, locale.value), one.withheld ? word('withheld', { company: asWritten(props.called(one.id)) }) : null, one.parts_that_failed > 0 ? tn('strategy.group.lines.failed', one.parts_that_failed, { company: asWritten(props.called(one.id)) }) : null].filter(Boolean),
    };
}));
const has = (as) => rows.value.some(({ places }) => places.some((one) => one.as === as));
</script>

<template>
  <div class="who" :style="{ '--countries': countries.length }">
    <div v-if="countries.length > 0" class="who__head" aria-hidden="true"><span /><p><span v-for="one in countries" :key="one.code" :class="{ 'is-shared': one.isShared }">{{ one.name }}</span></p></div>
    <article v-for="one in rows" :key="one.id">
      <header>
        <h3><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ one.name }}</bdi></OpenableName><small v-if="one.isPlanned">{{ word('isPlanned') }}</small></h3>
        <dl v-if="one.is.length > 0"><div v-for="part in one.is" :key="part.key"><dt>{{ part.label }}</dt><dd>{{ part.said }}</dd></div></dl>
        <p v-if="one.books"><span>{{ word('books') }}</span> {{ isolateFigures(one.books) }}</p>
        <p v-for="note in one.notes" :key="note">{{ isolateFigures(note) }}</p>
      </header>
      <div class="who__says">
        <ul v-if="!one.isSilent" class="who__thread">
          <li v-for="place in one.places" :key="place.code" :class="{ 'is-none': !place.as, 'is-shared': place.isShared && place.as }">
            <i :class="`is-${place.as ?? 'none'}`" aria-hidden="true" />
            <span class="who__place">{{ place.name }}</span><small v-if="place.as">{{ stand(place.as) }}</small><span v-else class="sr-only">{{ stand('notThere') }}</span>
          </li>
        </ul>
        <p v-else class="who__silent"><i aria-hidden="true" />{{ one.silent }}</p>
        <div v-if="one.missing.length > 0 || one.gaps.length > 0" class="who__lacks">
          <p v-if="one.missing.length > 0">{{ stand('lacks', { what: formatList(one.missing, locale) }) }}</p>
          <SaidLines v-if="one.gaps.length > 0" :said="one.gaps" />
          <OpenableLink class="who__fill" :to="pageOf('/strategy/onboarding', one.id)">{{ t('strategy.group.planning.fill') }}</OpenableLink>
        </div>
        <p v-else-if="one.isReady">{{ t('strategy.group.planning.ready') }}</p>
      </div>
    </article>
    <p v-if="has('sells') || has('plans')" class="who__key" aria-hidden="true"><span v-if="has('sells')"><i class="is-sells" />{{ stand('sells') }}</span><span v-if="has('plans')"><i class="is-plans" />{{ stand('plans') }}</span></p>
  </div>
</template>

<style scoped>
.who { --bead: 20px; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); }
.who p, .who dl, .who dd { margin: 0; }
.who__head, .who article { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 0 var(--space-6); min-width: 0; }
.who__head p { align-items: end; margin: 0; }
.who__head { margin-block-end: calc(-1 * var(--space-3)); color: var(--text-3); }
.who__head p, .who__thread { display: grid; grid-template-columns: repeat(var(--countries), minmax(0, 1fr)); gap: 0 var(--space-3); }
.who__head .is-shared { font-weight: var(--weight-name); color: var(--text); }
.who header { display: grid; align-content: start; gap: var(--space-1); min-width: 0; color: var(--text-2); }
.who h3 { margin: 0 0 var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.who h3 small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.who dl { display: grid; gap: var(--space-1); }
.who dl div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.who dt, .who header p > span { font-weight: var(--weight-text); color: var(--text-3); }
.who__says { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.who__thread { margin: 0; padding: 0; list-style: none; }
.who__thread li { position: relative; display: grid; justify-items: start; gap: var(--space-1); min-width: 0; min-block-size: var(--bead); }
.who__thread li::before { content: ''; position: absolute; inset-block-start: calc(var(--bead) / 2 - 1px); inset-inline: 0 calc(-1 * var(--space-3)); block-size: 2px; background: var(--sky-deep); opacity: 0.6; }
.who__thread li:last-child::before { inline-size: 0; }
.who__place { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
.who i { position: relative; flex: none; box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); }
.who i.is-sells { background: linear-gradient(var(--sky-lit), var(--sky-hue)); }
.who i.is-plans { border: 4px solid var(--sky-hue); background: var(--tile); }
.who i.is-none { inline-size: 10px; block-size: 10px; margin: var(--space-1); border: 2px solid var(--text-3); background: var(--tile); }
.who__thread small { font-size: var(--type-1); color: var(--text-2); }
.who__silent { display: flex; align-items: center; gap: var(--space-3); min-block-size: var(--bead); color: var(--text-2); }
.who__silent i { flex: 0 1 6rem; block-size: 2px; border-radius: 0; background: repeating-linear-gradient(to right, var(--text-3) 0 6px, transparent 6px 12px); }
.who__lacks { display: grid; justify-items: start; gap: var(--space-1); color: var(--text-2); }
.who__fill { display: inline-flex; align-items: center; min-block-size: 40px; font-weight: var(--weight-name); color: var(--text); }
.who__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); color: var(--text-3); }
.who__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.who__key i { inline-size: 12px; block-size: 12px; }
.who__key i.is-plans { border-width: 3px; }
/* What a bead means is said once, in the key; beside each it is for whoever hears it. */
@media (min-width: 720px) {
  .who__thread small { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
@media (max-width: 719px) {
  .who__head, .who__key, .who__thread li.is-none { display: none; }
  .who article { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
  .who__thread { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); }
  .who__thread li { display: inline-flex; align-items: center; gap: var(--space-2); }
  .who__thread li::before { content: none; }
  .who__place { position: static; inline-size: auto; block-size: auto; clip-path: none; font-size: var(--type-2); font-weight: var(--weight-name); }
}
</style>
