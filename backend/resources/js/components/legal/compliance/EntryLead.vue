<script setup>
/*
 * How an entry of a register stands: the word for it with what is wrong, over the length of its time. Its days stand beside, on coral once
 * one of them is gone, and what it waits for from a person stands there on lime, with the one step the page gives into `step`.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import EntryDates from './EntryDates.vue';
import Gripping from '../../layout/Gripping.vue';
import ListedMark from './ListedMark.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { daysUntil, entryDates, quoted, recordPlace, referenceOf, said } from '../../../lib/compliance.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    record: { type: Object, required: true },
    /** The declaration of its register. */
    kind: { type: Object, required: true },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
    /** What is wrong with it, a sentence each. */
    wrong: { type: Array, default: () => [] },
    /** `confirm`, `ask` for a decision, `pending` with somebody, or nothing. */
    waits: { type: String, default: null },
});

const { t, tn, locale } = useI18n();

/** Its own days and the ones a rule counted for a country, the one that is gone or comes first at the top: that one is the figure of the piece. */
const counted = computed(() => props.record.deadlines.filter((one) => one.due_on).map((one, n) => ({
    key: `clock-${n}`, on: one.due_on, what: one.jurisdiction ? said(one.jurisdiction, locale.value, 'name') : t('legal.compliance.deadline.title'),
})));
const days = computed(() => [...counted.value, ...entryDates(props.record, props.kind, { t, locale: locale.value })].map((one) => ({ ...one, days: one.days ?? daysUntil(one.on) })).sort((a, b) => a.days - b.days));
/** Between now and the first of them, before it or after it, a dot for each day, as long as somebody could count them. */
const between = computed(() => { const many = Math.abs(days.value[0]?.days ?? 0); return !isEnded.value && many > 1 && many <= 92 ? many : 0; });
const isEnded = computed(() => props.record.standing === 'ended');
const dayHue = computed(() => (isEnded.value || days.value.length === 0 ? null : days.value[0].days < 0 ? 'coral' : props.record.standing === 'expiring' || counted.value.length > 0 ? 'amber' : null));
const far = (n) => (n === 0 ? t('legal.compliance.due.today') : tn(n < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', Math.abs(n), { n: formatNumber(Math.abs(n), { locale: locale.value }) }));
/** How much of its time is behind it, where it has a first and a last day. */
const spent = computed(() => {
    const { starts_on: from, ends_on: to } = props.record;
    if (!from || !to) return null;
    const [first, last] = [daysUntil(from), daysUntil(to)];
    if (last <= first) return null;

    return { part: Math.min(1, Math.max(0, -first / (last - first))), over: last < 0 && !isEnded.value, from: formatDate(from, locale.value), to: formatDate(to, locale.value) };
});
</script>

<template>
  <!-- Its days alone want less room than a step with its words. -->
  <Gripping form="step" :wide="waits ? 7 : 8" :rows="waits ? [170, 130] : [130, 100]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.compliance.report.status')" :wide="12" :grips="grips">
        <p class="standing">{{ said(record, locale, 'standing_label') }}</p>
        <ul v-if="wrong.length > 0" class="wrong"><li v-for="sentence in wrong" :key="sentence">{{ sentence }}</li></ul>
        <ListedMark v-for="mark in record.listed ?? []" :key="mark.name" :mark="mark" :name="mark.name" :entity="entity" />
        <p class="known">
          <span>{{ said(record, locale, 'status_label') }}</span>
          <span v-if="record.reference">{{ referenceOf(kind, record, locale).label }} <bdi class="mono">{{ record.reference }}</bdi></span>
          <span v-if="kind.versioned">{{ t('legal.compliance.evidence.version', { n: formatNumber(record.version, { locale }) }) }}</span>
          <router-link v-if="record.superseded_by_id" :to="recordPlace(workspace, record.module, record.superseded_by_id, entity)" class="link">{{ t('legal.compliance.entry.newerVersion') }}</router-link>
          <router-link v-if="record.supersedes_id" :to="recordPlace(workspace, record.module, record.supersedes_id, entity)" class="link">{{ t('legal.compliance.entry.olderVersion') }}</router-link>
        </p>
        <EntryDates v-if="days.length === 0 && !waits" class="undated" :record="record" :kind="kind" />
        <div v-if="spent" class="term">
          <div class="term__bar" aria-hidden="true"><Stretch v-if="spent.part > 0" :hue="spent.over ? 'coral' : isEnded ? 'graphite' : 'teal'" :round="10" :style="{ flexGrow: spent.part }" /><Stretch v-if="spent.part < 1" look="rest" :round="10" :style="{ flexGrow: 1 - spent.part }" /></div>
          <p class="term__ends"><span>{{ spent.from }}</span><span>{{ spent.to }}</span></p>
        </div>
        <p v-if="$slots.acts" class="do do--foot"><slot name="acts" /></p>
      </Tile>
    </template>
    <template v-if="waits || days.length > 0" #beside="{ grips }">
      <Tile v-if="waits" rank="signal" :title="t(waits === 'confirm' ? 'legal.compliance.entry.confirm' : 'legal.compliance.decision.title')" :grips="grips">
        <template v-if="record.decided && waits !== 'confirm'">
          <p class="step">{{ said(record.decided, locale) }}</p>
          <p class="note">{{ record.decided.changed_since ? t('legal.compliance.decision.changedSince') : waits === 'ask' ? t('legal.compliance.decision.bySomebodyElse') : t('legal.compliance.decision.requested', { name: quoted(record.decided.requested_by), moment: formatDateTime(record.decided.requested_at, locale) }) }}</p>
        </template>
        <p class="do"><slot name="step" /></p>
      </Tile>
      <Tile v-else :hue="dayHue" :title="t('legal.compliance.cost.when')" :grips="grips"><ul class="days"><li v-for="one in days" :key="one.key"><strong v-if="!isEnded">{{ isolateFigures(far(one.days)) }}</strong><span>{{ one.what }} {{ formatDate(one.on, locale) }}</span></li></ul><DotCount v-if="between > 0" class="between" :count="between" /></Tile>
    </template>
    <template v-if="waits" #default>
      <Tile :hue="dayHue" :title="t('legal.compliance.cost.when')"><ul v-if="days.length > 0" class="days"><li v-for="one in days" :key="one.key"><strong v-if="!isEnded">{{ isolateFigures(far(one.days)) }}</strong><span>{{ one.what }} {{ formatDate(one.on, locale) }}</span></li></ul><EntryDates v-else :record="record" :kind="kind" /><DotCount v-if="between > 0" class="between" :count="between" /></Tile>
    </template>
  </Gripping>
</template>

<style scoped>
/* The marks under an Arabic word at this size reach into the next line. */
.standing { margin: 0 0 var(--space-3); font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.wrong { display: grid; gap: var(--space-1); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.known { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.term { margin-block-start: auto; padding-block-start: var(--space-5); }
.term__bar { display: flex; gap: var(--space-1); block-size: var(--space-6); }
.term__bar > * { flex: 1 1 0; min-inline-size: var(--space-2); block-size: 100%; }
.term__ends { display: flex; justify-content: space-between; margin: var(--space-1) 0 0; font-size: var(--type-1); font-variant-numeric: tabular-nums; color: var(--text-2); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-3) 0 0; }
.do--foot { margin-block-start: auto; padding-block-start: var(--space-5); }
.term + .do--foot { margin-block-start: 0; padding-block-start: var(--space-4); }
.step { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.days { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.days li { display: grid; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.days strong { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.days li:first-child strong { font-size: var(--type-5); font-weight: var(--weight-lead); }
.between { margin-block-start: auto; padding-block-start: var(--space-4); }
.undated { margin-block-start: var(--space-1); }
.link { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; }
</style>
