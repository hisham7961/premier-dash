<script setup>
/*
 * Every answer this duty has had, and what each rested on, latest first.
 *
 * What an answer was worked out from is kept with it. "Work it out again" runs that same rule on
 * those same readings and says whether it still gives the answer on record.
 */
import { ref } from 'vue';
import { duties as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { comma, said } from '../../../lib/legalDuty.js';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    duty: { type: Object, required: true },
    /** Rows of the `evaluations` answer. */
    rows: { type: Array, required: true },
});

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();

/** What came of working one out again, by its id. */
const found = ref({});

function again(row) {
    run(async () => {
        const { data } = await api.again(props.duty.id, row.id);
        found.value = { ...found.value, [row.id]: said(data.said, locale.value) };
    });
}
</script>

<template>
  <div>
    <ol class="past">
      <li v-for="row in rows" :key="row.id" class="past__one">
        <p class="past__when"><bdi>{{ formatDateTime(row.evaluated_at, locale) }}</bdi></p>
        <div class="past__what">
          <p class="past__status">{{ isolateFigures(t('legal.duty.history.on', { status: t(`legal.status.${row.status}`), date: formatDate(row.judged_on, locale) })) }}</p>
          <p class="past__quiet">{{ said(row.because, locale) }}</p>
          <p class="past__quiet">{{ t(`legal.duty.history.cause.${row.cause}`) }}<template v-if="row.caused_by">{{ comma(locale) }}<bdi>{{ row.caused_by }}</bdi></template></p>
          <p v-if="found[row.id]" role="status">{{ found[row.id] }}</p>
        </div>
        <UiButton v-if="!found[row.id]" size="sm" variant="ghost" :disabled="busy" @click="again(row)">{{ t('legal.duty.history.again') }}</UiButton>
      </li>
    </ol>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.past { container-type: inline-size; display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.past__one { display: grid; justify-items: start; gap: 0 var(--space-5); }
.past__what { min-width: 0; }
.past p { margin: 0; }
.past__when { color: var(--text-3); font-variant-numeric: tabular-nums; }
.past__status { font-size: var(--type-2); color: var(--text); }
.past__quiet { max-width: 46rem; color: var(--text-3); }
@container (min-width: 32rem) { .past__one { grid-template-columns: 11rem minmax(0, 1fr) auto; } }
</style>
