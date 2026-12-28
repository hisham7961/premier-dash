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
        <div class="past__what">
          <p class="past__status">{{ isolateFigures(t('legal.duty.history.on', { status: t(`legal.status.${row.status}`), date: formatDate(row.judged_on, locale) })) }}</p>
          <p class="past__quiet">{{ said(row.because, locale) }}</p>
          <p class="past__quiet">
            {{ t(`legal.duty.history.cause.${row.cause}`) }}<template v-if="row.caused_by">{{ comma(locale) }}<bdi>{{ row.caused_by }}</bdi></template>{{ comma(locale) }}<bdi>{{ formatDateTime(row.evaluated_at, locale) }}</bdi>
          </p>
          <p v-if="found[row.id]" class="past__found" role="status">{{ found[row.id] }}</p>
        </div>
        <button v-if="!found[row.id]" type="button" class="past__again" :disabled="busy" @click="again(row)">{{ t('legal.duty.history.again') }}</button>
      </li>
    </ol>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.past { margin: 0; padding: 0; list-style: none; }
.past__one { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-5); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.past__one:last-child { border-block-end: 0; }
.past__what { flex: 1 1 22rem; min-width: 0; }
.past__what p { margin: 0; }
.past__status { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.past__quiet { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.past__found { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.past__again { padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.past__again:disabled { color: var(--text-muted); cursor: default; }
</style>
