<script setup>
/*
 * The companies somebody began to enter and did not finish: how far each has come, part by part, and the way on. It stands on the
 * signal of the page that asked for them.
 */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** The answer of `/legal/onboarding`. */
    answer: { type: Object, default: null },
});

const { t, locale } = useI18n();
const opens = useOpenable();

const rows = computed(() => (props.answer?.data.unfinished ?? []).map((one) => ({
    id: one.entity.id,
    name: nameOf(one.entity, locale.value),
    parts: one.parts,
    gone: one.gone_through,
    about: [
        t('legal.onboarding.gone', { n: formatNumber(one.gone_through, { locale: locale.value }), all: formatNumber(one.parts, { locale: locale.value }) }),
        one.next ? t('legal.onboarding.next', { part: nameOf(one.next, locale.value) }) : t('legal.onboarding.onlyFinish'),
    ].join(' '),
    last: one.started_by ? t('legal.onboarding.last', { who: nameIn(one.started_by), on: formatDate(one.last_at, locale.value) }) : null,
    to: opens({ name: 'legal.onboarding.steps', params: { entity: one.entity.id } }),
})));
</script>

<template>
  <ul class="begun">
    <li v-for="row in rows" :key="row.id">
      <bdi class="begun__name">{{ row.name }}</bdi>
      <span class="begun__parts" aria-hidden="true"><i v-for="n in row.parts" :key="n" :class="{ gone: n <= row.gone }" /></span>
      <span class="begun__about">{{ isolateFigures(row.about) }}</span>
      <span v-if="row.last" class="begun__about">{{ isolateFigures(row.last) }}</span>
      <UiButton v-if="row.to" class="begun__go" variant="primary" size="sm" :to="row.to" :aria-label="t('legal.onboarding.continueWith', { name: row.name })">{{ t('legal.onboarding.continue') }}</UiButton>
    </li>
  </ul>
</template>

<style scoped>
.begun { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.begun li { display: grid; justify-items: start; min-width: 0; }
.begun__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.begun__parts { display: flex; gap: var(--space-1); inline-size: min(100%, 320px); margin-block: var(--space-2); }
.begun__parts i { flex: 1; block-size: 10px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px currentColor; }
.begun__parts .gone { background: currentColor; }
.begun__about { font-size: var(--type-1); line-height: var(--leading-body); }
.begun__go { margin-block-start: var(--space-3); }
/* Alone on a page of its own it is one line: who, how far, and the way on at its end. */
@container (min-width: 46rem) {
    .begun li { grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr) auto; align-items: center; gap: 0 var(--space-5); }
    .begun__name { grid-column: 1; grid-row: 1 / span 2; }
    .begun__parts { grid-column: 1; grid-row: 3; }
    .begun__about { grid-column: 2; }
    .begun__go { grid-column: 3; grid-row: 1 / span 3; margin: 0; }
}
</style>
