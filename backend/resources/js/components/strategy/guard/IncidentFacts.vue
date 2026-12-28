<script setup>
/* Where an incident stands, how grave, urgent and sure it is, and what somebody can do with it now. */
import { computed } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import SeverityChip from '../SeverityChip.vue';
import StageBar from '../StageBar.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { guardianAt, INCIDENT_TONES, stepOf, VERDICTS } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useGuardAct, usePeople } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const { center, mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const people = usePeople(() => `/guard/incidents/${props.incident.id}/people`, () => mayPrepare.value);

const steps = computed(() => ['detect', 'diagnose', 'approve', 'work', 'measure', 'learn'].map((key) => ({ key, label: word(`steps.${key}`) })));
const facts = computed(() => {
    const one = props.incident;

    return [
        { key: 'holder', label: word('holder'), value: one.holder?.name ?? word('nobody'), sentence: one.holder === null, note: one.escalated_at ? word('escalated', { day: day(one.escalated_at) }) : null },
        { key: 'quiet', label: word('state'), value: one.quiet_until && one.state === 'snoozed' ? word('quietUntil', { day: day(one.quiet_until) }) : null, sentence: true },
        { key: 'guardian', label: word('guardian'), value: said(one.guardian_name), to: guardianAt(one.guardian), note: said(one.objective) },
        { key: 'seen', label: word('seen'), value: tn('strategy.guard.incident.seenTimes', one.seen_times, { last: day(one.last_seen_at) }), sentence: true, note: one.reopened_times > 0 ? tn('strategy.guard.incident.reopened', one.reopened_times) : null },
        { key: 'closes', label: word('closes'), value: ['settled', 'closed'].includes(one.state) ? null : said(one.closes), sentence: true },
        { key: 'data', label: word('dataAsOf'), value: one.data_as_of ? formatDateTime(one.data_as_of, locale.value) : t('strategy.parts.notKnown'), sentence: true },
        { key: 'verdict', label: word('verdict'), value: one.verdict ? t(`strategy.guard.verdicts.${one.verdict}`) : null, sentence: true },
    ];
});

const verdict = computed(() => ({ key: 'verdict', type: 'choice', label: word('verdictField'), hint: word('verdictHint'), required: true, options: VERDICTS.map((value) => ({ value, label: t(`strategy.guard.verdicts.${value}`) })) }));
const note = (required) => ({ key: 'note', type: 'long', label: word('note'), required });
const acts = computed(() => {
    if (!mayPrepare.value) return [];
    const { state, verdict: judged } = props.incident;
    const isLive = ['open', 'taken'].includes(state);

    return [
        state === 'open' && { key: 'take', label: word('take'), main: true, said: word('taken') },
        isLive && { key: 'give', label: word('give'), said: word('given'), fields: [{ key: 'holder_id', type: 'choice', label: word('giveField'), hint: word('giveHint'), required: true, options: people.value }] },
        isLive && { key: 'snooze', label: word('snooze'), said: word('snoozed'), fields: [{ key: 'until', type: 'date', label: word('until'), hint: word('untilHint'), required: true }, note(false)] },
        isLive && { key: 'mute', label: word('mute'), body: word('muteBody'), said: word('muted'), fields: [note(true)] },
        !isLive && { key: 'wake', label: word('wake'), main: true, said: word('woken') },
        state !== 'closed' && { key: 'close', label: word('close'), said: word('closed'), fields: [verdict.value, note(true)] },
        !isLive && !judged && { key: 'judge', label: word('judge'), said: word('judged'), fields: [verdict.value, note(false)] },
    ].filter(Boolean);
});
const act = (key, body) => center.post(`/guard/incidents/${props.incident.id}/${key === 'give' ? 'take' : key}`, body);
</script>

<template>
  <section class="stands">
    <p class="stands__said">{{ isolateFigures(said(incident.said)) }}</p>
    <dl class="stands__three">
      <div><dt>{{ word('state') }}</dt><dd><StatusChip :tone="INCIDENT_TONES[incident.state]" :label="said(incident.state_said)" /></dd></div>
      <div><dt>{{ word('severity') }}</dt><dd><SeverityChip :severity="incident.severity" /></dd></div>
      <div><dt>{{ word('urgency') }}</dt><dd>{{ said(incident.urgency_said) }}</dd></div>
    </dl>
    <ConfidenceNote :confidence="incident.confidence" />
    <StageBar :steps="steps" :at="stepOf(incident)" />
    <FactList :facts="facts" />
    <DecisionBar v-if="acts.length > 0" :acts="acts" :act="act" @done="emit('done')" />
    <p v-else class="stands__note">{{ t('strategy.guard.acts.none') }}</p>
  </section>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-4); }
.stands__said { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); }
.stands__three { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.stands__three dt { font-size: var(--type-1); color: var(--text-muted); }
.stands__three dd { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; }
.stands__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
