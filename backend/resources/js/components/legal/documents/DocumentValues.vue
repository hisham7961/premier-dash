<script setup>
/*
 * What was read off a paper, each beside the words it was read from, for a person to settle.
 *
 * A value is confirmed one at a time and with its own hash, so what is confirmed is what was on
 * screen when the button was pressed.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import CorrectDialog from './CorrectDialog.vue';
import PageSection from '../../PageSection.vue';
import ReadList from '../ReadList.vue';
import ReadRow from '../ReadRow.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useI18n } from '../../../i18n/index.js';
import { named, valueText } from '../../../lib/legalWords.js';
import { saidIn } from '../../../lib/bilingual.js';

const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { busy, refusals, act, forget, mayFile } = useDocumentActs(props, emit);

const values = computed(() => props.document.values);
const TONES = { proposed: 'warning', confirmed: 'positive', rejected: 'neutral' };

/*
 * Which reading a value came from and how sure it was. What is the same for every row is said once
 * above them, and a row says only what sets it apart.
 */
const ABOUT = {
    reading: (row) => row.extraction_version !== null
        && t('legal.document.values.reading', { n: formatNumber(row.extraction_version, { locale: locale.value }) }),
    certainty: (row) => row.confidence !== null
        && t('legal.document.values.certainty', { percent: formatPercent(Number(row.confidence) * 100, { locale: locale.value, decimals: 0 }) }),
};
const shared = computed(() => Object.keys(ABOUT).filter((name) => new Set(values.value.map(ABOUT[name])).size === 1));
const apart = (row) => Object.keys(ABOUT).filter((name) => !shared.value.includes(name)).map((name) => ABOUT[name](row)).filter(Boolean).join(' ');
const subtitle = computed(() => [
    t('legal.document.values.subtitle'),
    ...shared.value.map((name) => values.value[0] && ABOUT[name](values.value[0])),
    values.value.some((row) => row.quote_withheld) && t('legal.document.quoteWithheld'),
].filter(Boolean).join(' '));

const text = (row) => valueText(row.value, { t, tn, locale: locale.value });
/** Nobody settles a value they were not shown, and one withheld came without its hash. */
const mayDecide = (row) => mayFile.value && row.value_sha256 !== null;
const decided = (row) => t('legal.document.decided', { who: named(row.decided_by), when: formatDate(row.decided_at, locale.value) });

const acting = ref(null);
const correcting = ref(null);
const refusing = ref(null);
const reason = ref('');

function confirm(row) {
    acting.value = row.id;

    return act(`values/${row.id}/confirmation`, { value_sha256: row.value_sha256 });
}
async function correct(corrected) {
    if (await act(`values/${correcting.value.id}/confirmation`, { value_sha256: correcting.value.value_sha256, corrected })) correcting.value = null;
}
async function reject() {
    if (await act(`values/${refusing.value.id}/rejection`, { value_sha256: refusing.value.value_sha256, reason: reason.value || null })) refusing.value = null;
}
function open(dialog, row) {
    forget();
    acting.value = null;
    reason.value = '';
    (dialog === 'correcting' ? correcting : refusing).value = row;
}
</script>

<template>
  <PageSection v-if="values.length > 0" :title="t('legal.document.values.title')" :subtitle="isolateFigures(subtitle)">
    <ReadList>
      <ReadRow v-for="row in values" :key="row.id" :name="t(`legal.document.valueKind.${row.kind}`)" :passage="row">
        <template #marks>
          <StatusChip v-if="row.state !== 'proposed' || !mayDecide(row)" :tone="TONES[row.state]" :label="t(`legal.document.values.state.${row.state}`)" />
        </template>
        <template #value>
          <bdi v-if="text(row)">{{ isolateFigures(text(row)) }}</bdi>
          <template v-else>{{ saidIn(row.withheld_because, locale) ?? t('legal.document.values.withheld') }}</template>
        </template>
        <p v-if="apart(row)" class="line">{{ isolateFigures(apart(row)) }}</p>
        <p v-if="row.rejection_reason && !row.quote_withheld" class="line"><bdi>{{ row.rejection_reason }}</bdi></p>
        <p v-if="row.decided_at" class="line">{{ isolateFigures(decided(row)) }}</p>
        <RefusalNote v-if="acting === row.id" class="refused" :reasons="refusals" />
        <template v-if="row.state === 'proposed' && mayDecide(row)" #acts>
          <UiButton size="sm" variant="secondary" :loading="busy && acting === row.id" @click="confirm(row)">{{ t('legal.document.values.confirm') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="open('correcting', row)">{{ t('legal.document.values.correct') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="open('refusing', row)">{{ t('legal.document.values.reject') }}</UiButton>
        </template>
      </ReadRow>
    </ReadList>
  </PageSection>

  <CorrectDialog :row="correcting" :read-as="correcting ? text(correcting) : null" :busy="busy" :refusals="refusals" @close="correcting = null" @corrected="correct" />

  <ActDialog
    :open="refusing !== null"
    :title="t('legal.document.values.rejectTitle')"
    :action="t('legal.document.values.reject')"
    :body="t('legal.document.values.rejectBody')"
    size="sm"
    :busy="busy"
    :refusals="refusals"
    @close="refusing = null"
    @done="reject"
  >
    <UiField :label="t('legal.document.values.rejectReason')" for-id="value-reason">
      <UiInput id="value-reason" v-model="reason" dir="auto" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.refused { margin-block-start: var(--space-2); }
</style>
