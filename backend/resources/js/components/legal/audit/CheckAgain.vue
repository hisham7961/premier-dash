<script setup>
/*
 * The same check asked now, about days the reader chooses.
 *
 * The runs keep what was found and not the figures it was found in. Some checks set two of those side
 * by side month by month, and that is worked out here, when somebody wants to see it.
 */
import { computed, reactive, ref, useId, watch } from 'vue';
import FigureRows from './FigureRows.vue';
import LeftOut from './LeftOut.vue';
import Tile from '../../layout/Tile.vue';
import RecordLink from './RecordLink.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatDateRange, formatNumber, toApiDate } from '../../../lib/format.js';
import { inLanguage, knownByNumber, recordName, saidByAll } from '../../../lib/legalAudit.js';

const props = defineProps({
    check: { type: String, required: true },
    companyId: { type: Number, required: true },
});

const { t, tn, locale } = useI18n();
const { entityId } = useLegalEntity();
const { busy, refusals, run, forget } = useAct();
const id = useId();

const year = new Date().getUTCFullYear();
const days = reactive({ from: `${year}-01-01`, to: toApiDate(new Date()) });
const answer = ref(null);

watch(() => [props.check, props.companyId], () => { answer.value = null; forget(); });

const look = () => run(async () => {
    answer.value = null;
    answer.value = (await api.check(entityId.value, props.check, { company_id: props.companyId, ...days })).data;
});

const number = (value) => formatNumber(value, { locale: locale.value });
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const result = computed(() => answer.value?.result ?? null);
const table = computed(() => result.value?.figures?.table ?? null);
const reasons = computed(() => [...new Set((answer.value?.not_checked ?? []).map((row) => words(row, 'reason')).filter(Boolean))]);

const evidence = computed(() => result.value?.evidence ?? []);
/** The months are in the table already, each with its figures. */
const listed = computed(() => (table.value !== null && evidence.value.every((row) => row.kind === 'month') ? [] : evidence.value));
const saidOnce = computed(() => (evidence.value.every((row) => recordName(row, locale.value) !== null)
    ? saidByAll(evidence.value, (row) => words(row, 'note'))
    : null));

/** What a row says beside its record: what was found, unless that is said over all of them, and the day. */
const beside = (row) => [saidOnce.value === null && words(row, 'note'), row.date && formatDate(row.date, locale.value)].filter(Boolean);

const verdict = computed(() => {
    if (result.value === null) return null;

    return [
        result.value.affected > 0
            ? tn('legal.audit.check.foundHere', result.value.affected, { n: number(result.value.affected) })
            : t('legal.audit.check.nothing'),
        result.value.examined !== null && `${t('legal.audit.examined', { n: number(result.value.examined) })}.`,
        evidence.value.length < result.value.affected && t('legal.audit.check.first', { n: number(evidence.value.length) }),
        saidOnce.value !== null && t('legal.audit.each', { said: saidOnce.value }),
    ].filter(Boolean).join(' ');
});
</script>

<template>
  <Tile :title="t('legal.audit.check.another')">
    <form class="days" @submit.prevent="look">
      <UiField :label="t('legal.audit.check.from')" :for-id="`${id}-from`">
        <UiInput :id="`${id}-from`" v-model="days.from" type="date" />
      </UiField>
      <UiField :label="t('legal.audit.check.to')" :for-id="`${id}-to`">
        <UiInput :id="`${id}-to`" v-model="days.to" type="date" />
      </UiField>
      <UiButton type="submit" class="days__look" :loading="busy" :disabled="!days.from || !days.to" @click.prevent="look">{{ t('legal.audit.check.look') }}</UiButton>
    </form>
    <RefusalNote :reasons="refusals" />

    <div v-if="answer" class="answer" role="status">
      <p class="answer__days figures">{{ isolateFigures(formatDateRange(answer.from, answer.to, locale)) }}</p>
      <p v-if="verdict">{{ isolateFigures(verdict) }}</p>
      <p v-for="reason in reasons" :key="reason">{{ isolateFigures(reason) }}</p>

      <FigureRows v-if="table" :table="table" />
      <ul v-if="listed.length > 0" class="records">
        <li v-for="(row, index) in listed" :key="index">
          <RecordLink v-if="recordName(row, locale)" :reference="recordName(row, locale)" :kind="knownByNumber(row) ? row.kind : 'account'" :link="row.link" :company-id="companyId" />
          <span v-for="one in beside(row)" :key="one">{{ isolateFigures(one) }}</span>
        </li>
      </ul>
      <LeftOut v-if="result?.unjudged?.length > 0" class="answer__left" :title="t('legal.audit.check.leftOut')" :notes="result.unjudged" />
    </div>
  </Tile>
</template>

<style scoped>
.days { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.days > * { flex: 0 1 190px; }
.days > .days__look { flex: 0 0 auto; }
.answer { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.answer p { margin: 0; max-width: 76ch; }
.answer__days { font-weight: 500; }
.answer > .answer__days, .answer > .answer__left { margin-block-start: var(--space-2); }
.records { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.records li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); border-block-start: 1px solid var(--border); color: var(--text-muted); }
</style>
