<script setup>
/*
 * What is asked of the business, one row for each requirement, open on the rules that ask for it and
 * the exemptions that let it off.
 *
 * Two rules for the same thing are one row that names both. An exemption stays on the row after it
 * has ended, with the day it did. The list stands under the name of its country, so a row names the activities alone. What
 * nobody could settle comes first, then what has a day, the nearest before the others.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { APPLICABILITY_TONES, activityNames } from '../../../lib/legalIndustries.js';

const props = defineProps({
    requirements: { type: Array, required: true },
    /** The activities the platform knows by name. */
    activities: { type: Array, required: true },
});

const { t, locale } = useI18n();
const named = (codes) => activityNames(codes, props.activities, locale.value);

const settled = ({ applicability }) => applicability !== 'unknown';
const inTheirOrder = computed(() => props.requirements.toSorted((a, b) => settled(a) - settled(b) || (a.due_on ?? '9').localeCompare(b.due_on ?? '9')));

const rows = computed(() => inTheirOrder.value.map((one) => ({
        ...one,
        key: one.obligation_id,
        name: inLocale(one, 'title', locale.value),
        about: one.activities.length > 0 ? named(one.activities) : null,
        state: t(`legal.industries.applicability.${one.applicability}`),
        tone: APPLICABILITY_TONES[one.applicability],
        aside: one.due_on ? `${t('legal.industries.due')} ${formatDate(one.due_on, locale.value)}` : null,
})));

const facts = (one) => [
    { key: 'period', label: t('legal.industries.period'), value: one.period_start ? formatDateRange(one.period_start, one.period_end, locale.value) : null },
    { key: 'due', label: t('legal.industries.due'), value: one.due_on ? formatDate(one.due_on, locale.value) : t('legal.industries.dueUnknown') },
];

const version = (rule) => (rule.in_force
    ? t('legal.industries.ruleFrom', { v: asWritten(rule.version_label), on: formatDate(rule.effective_from, locale.value) })
    : t('legal.industries.ruleOver', { v: asWritten(rule.version_label) }));

/* Whom the rule asks: by name, everybody but the named, or everybody. */
const reads = (rule) => [
    rule.asks_for.length > 0 ? t('legal.industries.asksFor', { activities: named(rule.asks_for) }) : null,
    rule.leaves_out.length > 0 ? t('legal.industries.leavesOut', { activities: named(rule.leaves_out) }) : null,
].filter(Boolean).join(' ') || t('legal.industries.asksEverybody');

const letOff = (one) => [
    t(one.is_full ? 'legal.industries.exemptFull' : 'legal.industries.exemptPart', { scope: asWritten(one.scope) }),
    one.ended_on
        ? t('legal.industries.exemptEnded', { on: formatDate(one.ended_on, locale.value) })
        : t('legal.industries.exemptSince', { on: formatDate(one.effective_from, locale.value) }),
];
</script>

<template>
  <OpeningRows :rows="rows">
    <template #default="{ row }">
      <div class="parts">
        <section>
          <h4>{{ t('legal.industries.says') }}</h4>
          <ul class="rules">
            <li v-for="rule in row.rules" :key="rule.rule_version_id">
              <bdi class="rules__name">{{ inLocale(rule, 'title', locale) }}</bdi>
              <span class="rules__line">{{ isolateFigures(version(rule)) }}</span>
              <span class="rules__line">{{ reads(rule) }}</span>
            </li>
          </ul>
        </section>
        <section v-if="row.exemptions.length > 0">
          <h4>{{ t('legal.industries.exemptions') }}</h4>
          <ul class="rules">
            <li v-for="one in row.exemptions" :key="`${one.rule_version_id}-${one.effective_from}`">
              <bdi class="rules__name">{{ inLocale(one, 'title', locale) }}</bdi>
              <span v-for="line in letOff(one)" :key="line" class="rules__line">{{ isolateFigures(line) }}</span>
            </li>
          </ul>
        </section>
        <section>
          <FactList :facts="facts(row)" />
        </section>
      </div>
    </template>
  </OpeningRows>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-3) var(--space-6); }
@container (min-width: 40rem) { .parts { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
h4 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.rules { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.rules__name { font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); }
.rules__line { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
