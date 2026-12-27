<script setup>
/* What an account may do and how far: its right with its end and its reach, what it may ask and cost, the connector it runs on, and who said that it is right. */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import FactList from '../../legal/FactList.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    account: { type: Object, required: true }, life: { type: Object, required: true }, health: { type: Object, default: null }, connector: { type: Object, default: null },
    /** What may be done with it now, of `useConnectedAccountActs`. */
    acts: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.right.${key}`, values);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const n = (value) => formatNumber(value, { locale: locale.value });
const money = (amount, currency) => `${formatDecimal(amount, { decimals: decimalsOf(String(amount), 2), locale: locale.value })} ${currency}`;
const day = (moment) => formatDate(moment, locale.value);
const of = (...keys) => props.acts.filter(({ key }) => keys.includes(key));

const secrets = computed(() => props.account.secrets.filter(({ is_there: there }) => there).map((one) => ({
    key: one.key, name: named(one),
    about: [
        one.by ? word('since', { name: asWritten(one.by), day: day(one.since) }) : word('sinceNobody', { day: day(one.since) }),
        { text: one.until === null ? word('noEnd') : word(one.is_over ? 'endedOn' : 'endsOn', { day: day(one.until) }), tone: one.is_over || one.ends_soon ? 'danger' : null },
        (one.scopes ?? []).length > 0 ? `${word('reach')}: ${one.scopes.join(', ')}` : null,
    ].filter((line) => line !== null).map((line) => (typeof line === 'string' ? { text: line } : line)),
})));

const limits = computed(() => {
    const { asked_today: today, a_day: all } = props.health?.evidence ?? {};
    const budget = props.life.budget;

    return [
        { key: 'today', label: word('today'), value: all === null || all === undefined ? word('noLimit') : word('ofADay', { n: n(today ?? 0), all: n(all) }), sentence: true },
        ...(budget?.costs ? [
            { key: 'costs', label: word('costs'), value: inLanguage(locale.value, budget.says, budget.says_ar), sentence: true },
            { key: 'may', label: word('may'), value: budget.in_force ? money(budget.in_force.amount, budget.in_force.currency) : word('noBudget'), sentence: !budget.in_force, note: budget.waits ? word('waitsFor', { amount: money(budget.waits.amount, budget.waits.currency) }) : null },
            { key: 'spent', label: word('spent'), value: budget.this_month ? word('spentSays', { amount: money(budget.this_month.spent, budget.this_month.currency), n: n(budget.this_month.questions) }) : null, sentence: true },
        ] : [{ key: 'costs', label: word('costs'), value: t('enterprise.center.catalogue.noCost'), sentence: true }]),
    ];
});
const datasetOf = (key) => { const one = props.connector?.datasets.find((it) => it.key === key); return one ? named(one) : key; };
const proofs = computed(() => props.life.proofs.map((one, nth) => ({
    key: nth, name: word('proofBy', { dataset: datasetOf(one.dataset), name: one.by ?? '', at: formatDateTime(one.at, locale.value) }), about: [[word('versionIs', { n: n(one.version) }), one.kind === 'sandbox_verified' ? word('proofTrial') : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ')],
})));
const retired = computed(() => props.life.connector_retired);
</script>

<template>
  <div class="parts">
    <PageSection :title="word('title')">
      <template #actions><span class="acts"><UiButton v-for="act in of('renew', 'rotate', 'take_back_secret')" :key="act.key" size="sm" :variant="act.key === 'renew' ? 'primary' : 'ghost'" @click="act.run">{{ act.label }}</UiButton></span></template>
      <AlertBanner v-if="life.rights_beyond.length > 0" tone="warning" :title="word('beyond')" :body="word('beyondSays')" class="gap">
        <p class="mono">{{ life.rights_beyond.join(', ') }}</p>
        <template #actions><UiButton v-for="act in of('allow_rights')" :key="act.key" size="sm" @click="act.run">{{ act.label }}</UiButton></template>
      </AlertBanner>
      <p v-if="secrets.length === 0" class="quiet">{{ word('none') }}</p>
      <RowList v-else :rows="secrets" />
    </PageSection>
    <PageSection :title="word('limits')">
      <template #actions><UiButton v-for="act in of('set_budget')" :key="act.key" size="sm" variant="ghost" @click="act.run">{{ act.label }}</UiButton></template>
      <FactList :facts="limits" />
    </PageSection>
    <PageSection :title="word('version')">
      <template #actions><span class="acts"><UiButton v-for="act in of('move_version', 'back_version', 'take_diagnosis')" :key="act.key" size="sm" variant="ghost" @click="act.run">{{ act.label }}</UiButton></span></template>
      <p class="line">{{ life.version.runs_on === null ? t('enterprise.center.unknown') : word('versionIs', { n: n(life.version.runs_on) }) }}<template v-if="life.version.newer">. {{ word('newer', { n: n(life.version.newer) }) }}</template></p>
      <AlertBanner v-if="retired" tone="warning" :body="inLanguage(locale, retired.why, retired.why_ar)" />
      <p v-if="of('take_diagnosis').length > 0" class="quiet">{{ word('diagnosis') }}</p>
    </PageSection>
    <PageSection :title="word('proof')">
      <p v-if="proofs.length === 0" class="quiet">{{ word('proofNone') }}</p>
      <RowList v-else :rows="proofs" />
    </PageSection>
  </div>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); max-width: 60rem; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); }
.gap { margin-block-end: var(--space-3); }
.line { margin: 0; font-size: var(--type-1); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line + .quiet { margin-block-start: var(--space-2); }
.mono { margin: var(--space-2) 0 0; font-size: var(--type-1); overflow-wrap: anywhere; }
</style>
