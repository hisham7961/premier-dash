<script setup>
/* What one source can tell, each kind with how far it came as a line of days, and what can be asked of it now. */
import { computed } from 'vue';
import DaysLine from './DaysLine.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { COVERAGE, rhythm, rhythms } from '../../../lib/enterprise/connecting.js';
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
});
const emit = defineEmits(['changed']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.reading.${key}`, values);
const api = useEnterpriseApi();
const ui = useUiStore();
const at = computed(() => `/sources/${props.source.id}/streams`);
const streams = useEnterpriseResource((ask) => ask(at.value), { also: () => props.source.id });
useWhileUnderWay(() => (streams.data.value?.data ?? []).some(({ runs }) => (runs ?? []).length > 0), streams.load);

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
const now = (one) => dialog.ask({ title: word('now'), body: say(one.dataset, locale.value), action: word('now'), said: word('asked'), fields: [], send: () => run(one, { mode: 'incremental' }) });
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
const factsOf = (one) => [
    one.is_on && everyOf(one) !== null ? rhythm(everyOf(one), tn, locale.value) : null,
    one.coverage.to === null ? null : word('lag', { at: formatDateTime(one.coverage.to, locale.value, props.source.zone ?? undefined) }),
    one.is_on && one.next_at && !streams.data.value.why_not ? word('nextAt', { at: formatDateTime(one.next_at, locale.value) }) : null,
].filter(Boolean);
const aside = (one) => tn('enterprise.center.reading.aside', one.coverage.kept_aside, { n: n(one.coverage.kept_aside) });
</script>

<template>
  <ResourceState :resource="streams" :rows="4">
    <p v-if="streams.data.value.why_not && !onTheWay" class="note">{{ word('whyNot') }}: {{ say(streams.data.value.why_not, locale) }}</p>
    <NothingYet v-if="streams.data.value.data.length === 0" :text="word('nothingToTell')" />
    <ul v-else class="streams">
      <li v-for="one in streams.data.value.data" :key="one.dataset.code" class="stream" :class="{ 'stream--off': one.coverage.state.code === 'not_read' }">
        <div class="stream__head">
          <h4>{{ say(one.dataset, locale) }}</h4>
          <StatusChip :tone="COVERAGE[one.coverage.state.code] ?? 'neutral'" :label="say(one.coverage.state, locale)" />
        </div>
        <template v-if="one.coverage.state.code !== 'not_read'">
          <DaysLine :coverage="one.coverage" />
          <p class="quiet"><span v-for="fact in factsOf(one)" :key="fact" class="fact">{{ isolateFigures(fact) }}</span></p>
          <p v-if="one.coverage.why && one.coverage.why.code !== streams.data.value.why_not?.code" class="why">{{ say(one.coverage.why, locale) }}</p>
          <p v-if="one.coverage.kept_aside > 0" class="why"><router-link v-if="refusedAt" :to="refusedAt">{{ isolateFigures(aside(one)) }}</router-link><template v-else>{{ isolateFigures(aside(one)) }}</template></p>
          <p v-for="(it, nth) in one.runs" :key="nth" class="quiet">{{ say(it.mode ?? it, locale) }}: {{ say(it.state, locale) }}</p>
        </template>
        <div v-if="actsOf(one).length > 0" class="acts">
          <UiButton v-for="act in actsOf(one).filter(({ isMore }) => !isMore)" :key="act.key" size="sm" :variant="act.key === 'fill' ? 'secondary' : 'ghost'" @click="act.run">{{ act.label }}</UiButton>
          <details v-if="actsOf(one).some(({ isMore }) => isMore)" class="more">
            <summary :aria-label="word('more', what(one))">{{ t('enterprise.center.account.act.more') }}</summary>
            <div class="acts"><UiButton v-for="act in actsOf(one).filter(({ isMore }) => isMore)" :key="act.key" size="sm" variant="ghost" @click="act.run">{{ act.label }}</UiButton></div>
          </details>
        </div>
      </li>
    </ul>
    <LegalDialog :dialog="dialog" />
  </ResourceState>
</template>

<style scoped>
.streams { display: grid; margin: 0; padding: 0; list-style: none; }
.stream { display: grid; gap: 8px; padding-block: 14px; border-block-start: 1px solid var(--border); }
.stream:first-child { border-block-start: 0; padding-block-start: 0; }
.stream:last-child { padding-block-end: 0; }
.stream--off { grid-template-columns: minmax(0, 1fr) auto; align-items: center; }
.stream__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 12px; }
h4 { margin: 0; font-size: 15px; font-weight: 600; }
.quiet { margin: 0; font-size: 14px; color: var(--text-muted); }
.fact + .fact::before { content: ''; display: inline-block; width: 1px; height: 0.8em; margin-inline: 10px; background: var(--border-control); vertical-align: -0.05em; }
.why, .note { margin: 0; font-size: 14px; line-height: 1.6; }
.note { padding-block-end: 12px; }
.why a { color: var(--brand-ink); font-weight: 600; }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin-inline-start: -10px; }
.more summary { display: inline-flex; align-items: center; min-height: 32px; padding-inline: 10px; font-size: 14px; font-weight: 500; color: var(--text-muted); cursor: pointer; }
.more .acts { margin: 0; }
@media (max-width: 560px) { .fact { display: block; } .fact + .fact::before { content: none; } .stream--off { grid-template-columns: 1fr; } }
</style>
