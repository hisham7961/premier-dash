<script setup>
/* When a look ran, why, how it ended and whose books it opened. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ look: { type: Object, required: true } });

const { t, tn, locale } = useI18n();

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
    { key: 'books', label: t('legal.monitoring.companies'), value: books.value },
    // Only a look at the law can put a changed text to a model.
    { key: 'research', label: t('legal.monitoring.research'), value: props.look.subject.code === 'regulatory_changes' ? said(props.look.research, locale.value) : null },
].filter(({ value }) => value));
</script>

<template>
  <section :aria-label="t('legal.monitoring.about')">
    <h3 class="sr-only">{{ t('legal.monitoring.about') }}</h3>
    <dl class="facts">
      <div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div>
    </dl>
  </section>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
dt { color: var(--text-2); }
dd { margin: 0; }
</style>
