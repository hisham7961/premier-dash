<script setup>
/* What was found about one past period, with the rules it was read under. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import RequestList from './RequestList.vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalAudit.js';

const props = defineProps({
    finding: { type: Object, default: null },
    entity: { type: Number, default: null },
    /** What the periods of this comparison are called: `(key) => string`. */
    name: { type: Function, required: true },
    mayAsk: { type: Boolean, default: false },
});
defineEmits(['close', 'ask', 'finish', 'changed']);

const { t, locale } = useI18n();
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);

const FIGURES = [
    ['tax_recorded', 'col.recorded'],
    ['tax_estimated', 'col.byRule'],
    ['difference', 'col.difference'],
    ['sales_base', 'law.sales'],
    ['sales_base_at_a_decided_rate', 'law.salesAtARate'],
    ['sales_base_without_a_decided_rate', 'law.salesWithoutARate'],
    ['purchases_base', 'law.purchases'],
    ['purchases_without_a_country', 'law.purchasesWithoutACountry'],
];
const figures = computed(() => FIGURES
    .filter(([key]) => props.finding?.figures?.[key] !== undefined)
    .map(([key, label]) => ({ key, label: t(`legal.audit.${label}`), value: props.finding.figures[key] })));

/** `Version 2025.01, 1 Jul – 30 Sep 2025`, and a version nothing has replaced yet says since when. */
const read = (rule) => [
    rule.version && t('legal.audit.law.version', { version: rule.version }),
    rule.from && (rule.to ? formatDateRange(rule.from, rule.to, locale.value) : t('legal.audit.law.since', { date: formatDate(rule.from, locale.value) })),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

const title = computed(() => (props.finding === null ? '' : formatList(props.finding.affected_periods.map(props.name), locale.value)));
</script>

<template>
  <UiModal :open="finding !== null" :title="title" size="lg" @close="$emit('close')">
    <div v-if="finding" class="one">
      <p class="one__said">{{ isolateFigures(words(finding, 'finding_type_description')) }}</p>

      <p v-if="finding.figures_state === 'not_permitted'" class="one__quiet">{{ words(finding, 'figures_reason') }}</p>
      <dl v-else-if="figures.length > 0" class="one__figures">
        <div v-for="figure in figures" :key="figure.key">
          <dt>{{ figure.label }}</dt>
          <dd><MoneyText :value="figure.value" :currency="finding.currency" :decimals="finding.currency_decimals" /></dd>
        </div>
      </dl>

      <template v-if="finding.rules.length > 0">
        <h3>{{ t('legal.audit.law.rules') }}</h3>
        <ul>
          <li v-for="(rule, index) in finding.rules" :key="index">
            {{ words(rule, 'title') }}
            <span class="one__quiet figures">{{ isolateFigures(read(rule)) }}</span>
          </li>
        </ul>
      </template>

      <h3>{{ t('legal.audit.finding.toDo') }}</h3>
      <p>{{ isolateFigures(words(finding, 'remediation')) }}</p>

      <h3>{{ t('legal.audit.finding.confidence') }}</h3>
      <p>{{ isolateFigures(words(finding, 'confidence_description')) }}</p>

      <template v-if="finding.requests.length > 0">
        <h3>{{ t('legal.audit.finding.requests') }}</h3>
        <RequestList :requests="finding.requests" :entity="entity" @finish="$emit('finish', $event)" @changed="$emit('changed')" />
      </template>
    </div>
    <template #footer>
      <UiButton @click="$emit('close')">{{ t('app.close') }}</UiButton>
      <UiButton v-if="mayAsk" variant="primary" @click="$emit('ask')">{{ t('legal.audit.finding.ask') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.one { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.one p { margin: 0; }
.one h3 { margin: var(--space-3) 0 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.one ul { margin: 0; padding: 0; list-style: none; }
.one__said { font-size: var(--type-2); }
.one__quiet { color: var(--text-muted); }
.one__figures { margin: var(--space-2) 0 0; border: 1px solid var(--border); border-radius: var(--radius-md); }
.one__figures > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); padding: var(--space-2) var(--space-4); border-block-end: 1px solid var(--border); }
.one__figures > div:last-child { border-block-end: 0; }
.one__figures dt { color: var(--text-muted); }
.one__figures dd { margin: 0; }
</style>
