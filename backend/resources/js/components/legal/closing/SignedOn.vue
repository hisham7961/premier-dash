<script setup>
/*
 * What one version of a period was signed on: when the books had been read, what was not done, what
 * was accepted as missing and what was explained. Asked for when it is opened.
 */
import { computed } from 'vue';
import ResourceState from '../../ResourceState.vue';
import { isolateFigures } from '../../figureText.js';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    period: { type: Number, required: true },
    number: { type: Number, required: true },
});

const { t, locale } = useI18n();
const kept = useResource((signal) => api.version(props.period, props.number, signal));
const open = ({ target }) => { if (target.open && kept.state.value === 'idle') kept.load(); };

const figure = (n) => formatNumber(n, { locale: locale.value });
const named = (key, row, field) => t(`legal.closing.versions.${key}`, { what: asWritten(inLocale(row, field, locale.value)) });

const lines = computed(() => {
    const on = kept.data.value?.data.signed_on;
    if (!on) return [t('legal.closing.versions.notKept')];

    return [
        on.books_read_at && t('legal.closing.versions.readAt', { date: formatDateTime(on.books_read_at, locale.value) }),
        t('legal.closing.versions.steps', { done: figure(on.checklist.filter(({ complete }) => complete).length), all: figure(on.checklist.length) }),
        ...on.checklist.filter(({ complete }) => !complete).map((step) => named('left', step, 'label')),
        ...on.missing_data.filter(({ status }) => status === 'open').map((row) => named('missing', row, 'subject')),
        ...on.accepted_as_missing.map((row) => named('accepted', row, 'missing')),
        ...(on.explained ?? []).map((row) => named('explained', row, 'label')),
    ].filter(Boolean);
});
</script>

<template>
  <details class="signed" @toggle="open">
    <summary>{{ t('legal.closing.versions.signedOn') }}</summary>
    <ResourceState :resource="kept" :rows="2">
      <ul>
        <li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li>
      </ul>
    </ResourceState>
  </details>
</template>

<style scoped>
.signed { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.signed summary { width: fit-content; font-weight: 500; cursor: pointer; }
.signed summary:hover { color: var(--text); }
.signed ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; max-width: 46rem; }
</style>
