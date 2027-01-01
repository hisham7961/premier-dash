<script setup>
/*
 * What one source can tell, each kind with how far it came, and what can be asked of it now.
 *
 * All kinds stand on the same days, so that one that is behind, or begins later, is seen before it is read. What they
 * agree on is said once over them: how far they came, how often they are read, why they are not. A kind says only what is
 * not true of its neighbours, its next reading, and its acts at the end of its line.
 */
import { computed, watch } from 'vue';
import DaysLine from './DaysLine.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { COVERAGE, partsOf, rhythm, rhythms } from '../../../lib/enterprise/connecting.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const props = defineProps({
    source: { type: Object, required: true },
    /** Where the pages of this account tell of its rows that were not taken in. */
    refusedAt: { type: Object, default: null },
    /** Its account is not switched on yet, which is the next step and nothing that hinders this one. */
    onTheWay: { type: Boolean, default: false },
    /** The page around it says already until when it is complete and why nothing can be read. */
    isTold: { type: Boolean, default: false },
});
/** `read` hands over what the server answered, for a page that leads with it; `failed` says whether it did not answer. */
const emit = defineEmits(['changed', 'read', 'failed']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.reading.${key}`, values);
const api = useEnterpriseApi();
const ui = useUiStore();
const at = computed(() => `/sources/${props.source.id}/streams`);
const streams = useEnterpriseResource((ask) => ask(at.value), { also: () => props.source.id });
useWhileUnderWay(() => (streams.data.value?.data ?? []).some(({ runs }) => (runs ?? []).length > 0), streams.load);

watch(() => streams.data.value, (now) => { if (now) emit('read', now); }, { immediate: true });
watch(() => streams.error.value !== null && streams.error.value !== undefined, (now) => emit('failed', now));

const changed = async () => { await streams.load(); emit('changed'); };
const dialog = useDialog(changed);
const what = (one) => ({ what: say(one.dataset, locale.value) });
const n = (value) => formatNumber(value, { locale: locale.value });

const choose = (one) => dialog.ask({
    title: word('chooseTitle', what(one)), action: t('enterprise.center.steps.save'),
    fields: [
        { key: 'is_on', type: 'yes_no', label: word('isOn'), required: true },
        { key: 'every_minutes', type: 'choice', label: word('rhythm'), when: ({ is_on: on }) => on === 'yes', options: rhythms(one.offers, one.every_minutes).map((minutes) => ({ value: String(minutes), label: rhythm(minutes, tn, locale.value) })) },
        ...(one.offers.is_by_days ? [{ key: 'from_day', type: 'date', label: word('fromDay'), when: ({ is_on: on }) => on === 'yes', hint: [one.offers.oldest_day ? word('fromHint.reach', { day: formatDate(one.offers.oldest_day, locale.value) }) : null, word('fromHint.all')].filter(Boolean).join(' ') }] : []),
    ],
    held: { is_on: one.coverage.state.code === 'not_read' ? true : one.is_on, every_minutes: String(one.every_minutes ?? one.offers.usual_minutes), from_day: one.from_day },
    send: async (body) => {
        const answer = await api.put(`${at.value}/${one.dataset.code}`, { is_on: body.is_on, every_minutes: body.is_on ? Number(body.every_minutes) : null, from_day: body.is_on ? body.from_day ?? null : null });
        ui.toast(word(body.is_on ? 'chosen' : 'turnedOff'), 'success');

        return answer;
    },
});
/** What its connector does not tell any more has no rhythm to choose. It can be turned off, and that is all. */
const turnOff = (one) => dialog.ask({
    title: word('chooseTitle', what(one)), body: word('turnOffSays'), action: word('turnOff'), said: word('turnedOff'), fields: [],
    send: () => api.put(`${at.value}/${one.dataset.code}`, { is_on: false, every_minutes: null, from_day: null }),
});
const span = () => [{ key: 'from', type: 'date', label: word('first'), required: true }, { key: 'to', type: 'date', label: word('last'), required: true }];
const run = (one, body) => api.post(`${at.value}/${one.dataset.code}/runs`, body);
const now = (one) => dialog.ask({ title: word('now'), about: say(one.dataset, locale.value), note: props.source.name, action: word('now'), said: word('asked'), fields: [], send: () => run(one, { mode: 'incremental' }) });
const days = (one) => dialog.ask({ title: word('daysTitle', what(one)), action: word('days'), said: word('asked'), fields: span(), send: (body) => run(one, { mode: 'backfill', ...body }) });
/** The first gap is offered as it stands, so that what is missing is one press away. */
const fill = (one) => dialog.ask({
    title: word('daysTitle', what(one)), action: word('fill'), said: word('asked'), fields: span(), send: (body) => run(one, { mode: 'backfill', ...body }),
    held: { from: one.coverage.holes[0].first_day, to: one.coverage.holes[0].last_day },
});
const compare = (one) => dialog.ask({
    title: word('compareTitle', what(one)), body: word('compareSays'), action: word('compare'), said: word('asked'),
    fields: [...(one.offers.is_by_days ? span().map((field) => ({ ...field, required: false })) : []), { key: 'is_believed', type: 'yes_no', label: word('believed') }], send: (body) => run(one, { mode: 'reconcile', ...body }),
});
const again = (one) => dialog.ask({ title: word('againTitle', what(one)), body: word('againSays'), action: word('again'), said: word('asked'), fields: span().map((field) => ({ ...field, required: false })), send: (body) => api.post(`${at.value}/${one.dataset.code}/replay`, body) });

const actsOf = (one) => [
    ...(one.may.includes('read_now') ? [{ key: 'now', label: word('now'), run: () => now(one) }] : []),
    ...(one.may.includes('read_days') ? (one.coverage.holes.length > 0 ? [{ key: 'fill', label: word('fill'), run: () => fill(one) }] : []).concat({ key: 'days', label: word('days'), run: () => days(one), isMore: true }) : []),
    ...(one.may.includes('compare') ? [{ key: 'compare', label: word('compare'), run: () => compare(one), isMore: true }] : []),
    ...(one.may.includes('read_again') ? [{ key: 'again', label: word('again'), run: () => again(one), isMore: true }] : []),
    ...(one.may.includes('choose') ? [one.offers === null
        ? { key: 'off', label: word('turnOff'), run: () => turnOff(one) }
        : { key: 'choose', label: word(one.coverage.state.code === 'not_read' ? 'choose' : 'change'), run: () => choose(one) }] : []),
];
const everyOf = (one) => one.every_minutes ?? one.offers?.usual_minutes ?? null;
const isRead = (one) => one.coverage.state.code !== 'not_read';
const read = computed(() => (streams.data.value?.data ?? []).filter(isRead));
const rhythmOf = (one) => (one.is_on && everyOf(one) !== null ? rhythm(everyOf(one), tn, locale.value) : null);
const upTo = (one) => (one.coverage.to === null ? null : word('lag', { at: formatDateTime(one.coverage.to, locale.value, props.source.zone ?? undefined) }));
const whyOf = (one) => (one.coverage.why && one.coverage.why.code !== streams.data.value.why_not?.code ? say(one.coverage.why, locale.value) : null);
/** What all that are read say alike is said once over them, and by none of them. */
const alike = (of) => { const said = new Set(read.value.map(of)); return read.value.length > 1 && said.size === 1 ? [...said][0] : null; };
const shared = computed(() => ({ why: alike(whyOf), rhythm: alike(rhythmOf), upTo: alike(upTo) }));
const factsOf = (one) => [
    shared.value.rhythm === null ? rhythmOf(one) : null,
    shared.value.upTo === null ? upTo(one) : null,
    one.is_on && one.next_at && !streams.data.value.why_not ? word('nextAt', { at: formatDateTime(one.next_at, locale.value) }) : null,
].filter(Boolean);
/** The days all of them stand on, by the clock and by the calendar of the source. */
const axis = computed(() => {
    const lines = read.value.map(({ coverage }) => coverage).filter((one) => partsOf(one).length > 0);
    if (lines.length === 0) return null;
    const parts = lines.flatMap(partsOf);

    return {
        begin: Math.min(...parts.map(({ from }) => from)), end: Math.max(...parts.map(({ to }) => to)),
        first: lines.map(({ first_day: first, from }) => first ?? from).sort()[0], last: lines.map(({ last_day: last, to }) => last ?? to).sort().at(-1),
    };
});
const aside = (one) => tn('enterprise.center.reading.aside', one.coverage.kept_aside, { n: n(one.coverage.kept_aside) });

/*
 * The reading that nearly every kind of data shares. Said once over them all, in the words every register of the centre
 * uses for the same thing, so that a chip beside a kind always means that this kind is not like the rest.
 */
const all = computed(() => (streams.data.value?.data ?? []).map((one) => ({ ...one, howFar: say(one.coverage.state, locale.value) })));
/* The same reckoning the registers of the centre make over a column, made here over the kinds of data of one source. */
const grid = computed(() => sameForAll(
    [{ key: 'dataset', label: word('kind') }, { key: 'howFar', label: word('howFar') }, { key: 'acts', label: '' }],
    all.value,
    { of: (row, key) => (key === 'howFar' ? row.howFar : null), said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }) },
));
/* Where every kind says the same, the reckoning takes the whole column away; where most do, it names the usual value. */
const everySame = computed(() => !grid.value.columns.some(({ key }) => key === 'howFar'));
const isQuiet = (one) => everySame.value || isUsual(say(one.coverage.state, locale.value), grid.value.usual.howFar);
const usualSaid = computed(() => grid.value.forAll[0] ?? null);
const overAll = computed(() => [props.isTold ? null : shared.value.upTo, shared.value.rhythm === null ? null : word('allRead', { every: shared.value.rhythm }), shared.value.why, usualSaid.value].filter(Boolean));
</script>

<template>
  <ResourceState :resource="streams" :rows="4">
    <p v-if="streams.data.value.why_not && !onTheWay && !isTold" class="note">{{ word('whyNot') }}: {{ say(streams.data.value.why_not, locale) }}</p>
    <!-- What nearly every kind of data says is said once rather than beside each of them. -->
    <ul v-if="overAll.length > 0" class="overAll"><li v-for="one in overAll" :key="one">{{ isolateFigures(one) }}</li></ul>
    <NothingYet v-if="streams.data.value.data.length === 0" :text="word('nothingToTell')" stays />
    <template v-else>
      <ul class="streams">
        <li v-for="one in streams.data.value.data" :key="one.dataset.code" class="stream" :class="{ 'stream--off': !isRead(one) }">
          <div class="stream__head">
            <h4>{{ say(one.dataset, locale) }}</h4>
            <!-- Where this kind says no more than the line above, it is read out and not printed. -->
            <span v-if="isQuiet(one)" class="asUsual">{{ say(one.coverage.state, locale) }}</span>
            <StatusChip v-else :tone="COVERAGE[one.coverage.state.code] ?? 'neutral'" :label="say(one.coverage.state, locale)" />
          </div>
          <div v-if="isRead(one)" class="stream__days">
            <DaysLine :coverage="one.coverage" :axis="axis" />
            <p v-if="factsOf(one).length > 0" class="facts-line"><span v-for="fact in factsOf(one)" :key="fact" class="fact">{{ isolateFigures(fact) }}</span></p>
            <p v-if="whyOf(one) && shared.why === null" class="why">{{ whyOf(one) }}</p>
            <p v-if="one.coverage.kept_aside > 0" class="why"><router-link v-if="refusedAt" :to="refusedAt">{{ isolateFigures(aside(one)) }}</router-link><template v-else>{{ isolateFigures(aside(one)) }}</template></p>
            <p v-for="(it, nth) in one.runs" :key="nth" class="now">{{ say(it.mode ?? it, locale) }}: {{ say(it.state, locale) }}</p>
          </div>
          <div v-if="actsOf(one).length > 0" class="acts">
            <UiButton v-for="act in actsOf(one).filter(({ isMore }) => !isMore)" :key="act.key" size="sm" :variant="act.key === 'fill' ? 'secondary' : 'ghost'" :aria-label="`${act.label}: ${say(one.dataset, locale)}`" @click="act.run">{{ act.label }}</UiButton>
            <details v-if="actsOf(one).some(({ isMore }) => isMore)" class="more">
              <summary :aria-label="word('more', what(one))">{{ t('enterprise.center.account.act.more') }}</summary>
              <div class="acts"><UiButton v-for="act in actsOf(one).filter(({ isMore }) => isMore)" :key="act.key" size="sm" variant="ghost" :aria-label="`${act.label}: ${say(one.dataset, locale)}`" @click="act.run">{{ act.label }}</UiButton></div>
            </details>
          </div>
        </li>
      </ul>
      <div v-if="axis" class="stream stream--axis"><div class="axis"><bdi>{{ formatDate(axis.first, locale) }}</bdi><bdi>{{ formatDate(axis.last, locale) }}</bdi></div></div>
    </template>
    <LegalDialog :dialog="dialog" />
  </ResourceState>
</template>

<style scoped>
.streams { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
/* The name, its days, its acts: one line for each kind, and the days of all of them under each other. */
.stream { display: grid; grid-template-columns: minmax(0, 12rem) minmax(0, 1fr) 11rem; align-items: start; gap: var(--space-2) var(--space-5); }
.stream__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.stream__days { display: grid; gap: var(--space-1); min-inline-size: 0; padding-block-start: var(--space-1); }
.stream--off .acts { grid-column: 3; }
.stream--off h4 { font-weight: var(--weight-text); color: var(--text-muted); }
.stream--axis { margin-block-start: var(--space-2); }
.axis { grid-column: 2; direction: ltr; display: flex; justify-content: space-between; font-size: var(--type-1); color: var(--text-muted); }
h4 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.overAll { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.facts-line { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
/* Said once above, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.fact + .fact::before { content: ''; display: inline-block; width: 1px; height: 0.8em; margin-inline: var(--space-2); background: var(--border-control); vertical-align: -0.05em; }
.why, .note, .now { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note { padding-block-end: var(--space-3); }
.now { font-weight: var(--weight-name); }
.why a { color: inherit; text-decoration-line: underline; text-underline-offset: 3px; font-weight: var(--weight-name); }
.acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-1) var(--space-2); margin-block-start: calc(-1 * var(--space-1)); }
.more summary { display: inline-flex; align-items: center; min-height: 32px; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-muted); cursor: pointer; }
.more .acts { margin: 0; }
@media (max-width: 760px) {
  .streams { gap: var(--space-5); }
  .stream { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); }
  .stream__days { grid-area: 2 / 1 / auto / span 2; }
  .stream .acts, .stream--off .acts { grid-column: 2; grid-row: 1; }
  .stream:has(.more) .acts { grid-column: 1 / -1; grid-row: auto; justify-content: flex-start; margin-inline-start: calc(-1 * var(--space-3)); }
  .axis { grid-column: 1 / -1; }
  .fact { display: block; }
  .fact + .fact::before { content: none; }
}
</style>
