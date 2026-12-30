<script setup>
/* How far an employee may go by itself, what each piece of work may take, who agreed to it, and what it is there for. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import LevelNote from '../shared/LevelNote.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/workforce/cost.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.employee.${key}`, values);
const version = computed(() => props.one.in_force ?? props.one.open_version);
const terms = computed(() => version.value?.terms ?? null);
const lines = (list) => (list ?? []).map((one) => saidIn(one, locale.value)).filter(Boolean);
const TURNS = { manager: 'toManager', responsible: 'toResponsible', reviewer: 'toReviewer' };
const facts = computed(() => {
    const { limits, budget, escalate_to: turns } = terms.value;
    const count = (key, value) => formatNumber(key === 'seconds' ? value / 60 : value);
    const money = ['run', 'day', 'month'].filter((key) => budget[key] !== null);

    return [
        { key: 'version', label: word('version'), value: t('workforce.parts.result.version', { n: formatNumber(version.value.number) }), sentence: true, note: version.value.approved_by ? word('approvedBy', { name: asWritten(version.value.approved_by.name), day: formatDate(version.value.approved_at, locale.value) }) : null },
        ...Object.entries(limits).filter(([, value]) => value !== null).map(([key, value]) => ({ key, label: word(`limit.${key}`), value: count(key, value) })),
        ...money.map((key) => ({ key: `budget-${key}`, label: word(`budget.${key}`), value: written(budget[key], budget.currency ?? 'USD', locale.value) })),
        ...(money.length === 0 ? [{ key: 'none', label: word('budget.run'), value: word('noMoney'), sentence: true }] : []),
        { key: 'model', label: word('model'), value: terms.value.model ? word(`models.${terms.value.model.policy}`) : null, sentence: true },
        { key: 'turns', label: word('escalate'), value: TURNS[turns] ? word(TURNS[turns]) : null, sentence: true },
    ];
});
const goals = computed(() => (terms.value?.goals ?? []).map((one) => [saidIn(one, locale.value), one.target].filter(Boolean).join(': ')));
</script>

<template>
  <WorkforceRegion :title="word('limits')" :is-empty="() => terms === null" :empty="word('noTerms')">
    <div class="terms">
      <LevelNote :level="one.level" />
      <p v-if="one.in_force && one.open_version" class="terms__note">{{ isolateFigures(word('openVersion', { n: formatNumber(one.open_version.number) })) }}</p>
      <div class="terms__two">
        <dl class="figures"><div v-for="fact in facts.filter((one) => !one.sentence)" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div></dl>
        <FactList :facts="facts.filter((one) => one.sentence)" />
      </div>
      <div class="terms__two"><template v-for="[name, list] in [['duties', lines(terms.duties)], ['goals', goals]]" :key="name">
        <section v-if="list.length > 0"><h3>{{ word(name) }}</h3><ul><li v-for="line in list" :key="line"><bdi>{{ isolateFigures(line) }}</bdi></li></ul></section>
      </template></div>
      <OpenableLink class="way" to="/workforce/governance">{{ word('governance') }}</OpenableLink>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.terms { display: grid; gap: var(--space-5); container-type: inline-size; }
.terms__two { display: grid; gap: var(--space-5); align-items: start; }
@container (min-width: 700px) { .terms__two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.figures { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: var(--space-4); margin: 0; }
.figures dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.figures dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.terms h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.terms ul { margin: 0; list-style: disc; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.terms__note { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.way { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
</style>
