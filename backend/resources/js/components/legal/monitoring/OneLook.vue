<script setup>
/*
 * One look: what it found and where to read it, what it could not see, and who was told.
 *
 * A notice written, an attempt to deliver it and a delivery confirmed are three counts, because one
 * of them is not proof of the next.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureStrip from '../../FigureStrip.vue';
import LookResult from './LookResult.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { counted, said } from '../../../lib/legalDuty.js';
import { findingLine, gapLine, gapsOf, isOneSentence, isUnfinished, saidOfEach } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ look: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, tn, locale: locale.value }));

const gaps = computed(() => gapsOf(props.look).map((gap) => gapLine(gap, words.value)));
const told = computed(() => ['people', 'notices', 'attempts', 'receipts']
    .map((key) => ({ key, label: t(`legal.monitoring.${key}`), metric: counted(props.look.told[key]), kind: 'count' })));

/** The books it opened, its own among them, and how many more there were that this reader may not name. */
const books = computed(() => {
    const named = [
        ...(props.look.read_own_entries ? [t('legal.monitoring.ownBooks')] : []),
        ...props.look.companies_read.map(({ name }) => asWritten(name)),
    ];
    const hidden = props.look.companies_read_count - props.look.companies_read.length;

    return named.length + hidden === 0
        ? t('legal.monitoring.noCompanies')
        : formatList([...named, ...(hidden > 0 ? [tn('legal.monitoring.moreCompanies', hidden)] : [])], locale.value);
});

const facts = computed(() => [
    { key: 'started', label: t('legal.monitoring.started'), value: formatDateTime(props.look.started_at, locale.value) },
    { key: 'why', label: t('legal.monitoring.why'), value: said(props.look.cause, locale.value) },
    { key: 'state', label: t('legal.monitoring.state'), value: said(props.look.state, locale.value) },
    { key: 'books', label: t('legal.monitoring.companies'), value: books.value, sentence: true },
    // Only a look at the law can put a changed text to a model.
    { key: 'research', label: t('legal.monitoring.research'), value: props.look.subject.code === 'regulatory_changes' ? said(props.look.research, locale.value) : null, sentence: true },
]);
</script>

<template>
  <div class="look">
    <section>
      <h3>{{ t('legal.monitoring.whatItFound') }}</h3>
      <p v-if="look.why" class="look__stopped">{{ said(look.why, locale) }}</p>
      <ul v-if="look.findings.length > 0" class="look__list">
        <li v-for="finding in look.findings" :key="finding.id">
          <component :is="finding.link ? 'router-link' : 'span'" :to="finding.link ?? undefined">{{ isolateFigures(findingLine(finding, words)) }}</component>
          <span v-for="one in saidOfEach(finding, locale)" :key="one" class="look__whose">{{ isolateFigures(one) }}</span>
          <span v-if="finding.company" class="look__whose"><bdi>{{ finding.company.name }}</bdi></span>
        </li>
      </ul>
      <LookResult v-if="!isUnfinished(look) && (look.found === 0 || isOneSentence(look) || look.findings_withheld > 0)" :look="{ ...look, left_out: [], not_looked: [] }" brief />
    </section>

    <section v-if="gaps.length > 0">
      <h3>{{ t('legal.monitoring.whatItMissed') }}</h3>
      <ul class="look__list"><li v-for="gap in gaps" :key="gap">{{ isolateFigures(gap) }}</li></ul>
    </section>

    <section>
      <h3>{{ t('legal.monitoring.whoWasTold') }}</h3>
      <FigureStrip v-if="look.told.notices > 0" :figures="told" />
      <p v-else class="look__quiet">{{ t('legal.monitoring.nobodyTold') }}</p>
    </section>

    <section>
      <h3>{{ t('legal.monitoring.about') }}</h3>
      <FactList :facts="facts" />
    </section>
  </div>
</template>

<style scoped>
.look { display: grid; gap: var(--space-4); }
.look h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); }
.look__list { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.look__list a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.look__whose { display: block; font-size: var(--type-1); color: var(--text-muted); }
.look__stopped { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.look__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
