<script setup>
/*
 * How long a paper has left, or what stands in the way of saying so.
 *
 * Days are counted to a day somebody vouched for. One read off the paper is shown as the day it
 * reads, with the button that settles it, because a count beside it would already have been believed.
 */
import { computed, ref } from 'vue';
import RecordLead from '../RecordLead.vue';
import DayDialog from './DayDialog.vue';
import LifeSpan from '../LifeSpan.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { counted, daysTo } from '../../../lib/legalWords.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, act, forget, mayFile, mayOblige } = useDocumentActs(props, emit);

const expiry = computed(() => props.document.expiry);
const day = computed(() => isolateFigures(formatDate(expiry.value.expires_on, locale.value)));
const days = computed(() => daysTo(expiry.value.days_remaining));
const current = computed(() => props.document.state === 'active');
const TONES = { lapsed: 'danger', lapsing: 'warning' };

const lead = computed(() => {
    if (!expiry.value.expires_on) return { label: t('legal.document.field.ends'), statement: t('legal.document.ends.none') };
    if (days.value === null) return { label: t('legal.document.field.ends'), statement: day.value };
    if (days.value === 0) return { label: t('legal.document.ends.left'), statement: t('legal.document.ends.today') };

    return { label: t(days.value > 0 ? 'legal.document.ends.left' : 'legal.document.ends.past'), metric: counted(Math.abs(days.value)) };
});

const renewing = ref(false);
function renew() {
    forget();
    renewing.value = true;
}
async function record(on) {
    if (await act('renewal-obligation', { due_on: on })) renewing.value = false;
}
</script>

<template>
  <RecordLead :label="lead.label" :metric="lead.metric" :statement="lead.statement ?? null" :large="days === null && Boolean(expiry.expires_on)" kind="count" v-bind="$attrs">
    <template #answer>
      <div v-if="days !== null" class="line">
        <StatusChip v-if="current && TONES[expiry.position]" :tone="TONES[expiry.position]" :label="t(`legal.document.view.${expiry.position}`, { n: expiry.window_days })" />
        <div class="figures">{{ day }}</div>
        <div>{{ t(`legal.document.provenance.${expiry.provenance}`) }}</div>
      </div>
      <p v-else-if="expiry.expires_on" class="line">{{ t('legal.document.ends.why.unconfirmed') }}</p>
      <p v-else class="line">{{ t('legal.document.ends.why.none') }}</p>

      <div v-if="current" class="acts">
        <UiButton v-if="expiry.proposed && mayFile" variant="primary" :loading="busy" @click="act('expiry-verification', { expires_on: expiry.expires_on })">
          {{ t('legal.document.confirmDate') }}
        </UiButton>
        <UiButton v-else-if="days !== null && !document.renewal && mayOblige" variant="secondary" @click="renew">
          {{ t('legal.document.renewal.record') }}
        </UiButton>
      </div>
      <p v-if="document.renewal" class="line">
        {{ isolateFigures(t('legal.document.renewal.done', { date: formatDate(document.renewal.due_on, locale) })) }}
      </p>
      <RefusalNote v-if="!renewing" :reasons="refusals" />
    </template>
    <template v-if="days !== null" #default><LifeSpan :from="document.issued_on" :to="expiry.expires_on" :near="expiry.window_days" :marks="document.renewal ? [{ key: 'renewal', on: document.renewal.due_on, name: t('legal.document.renewal.record') }] : []" /></template>
    <template v-if="$slots.standing" #standing><slot name="standing" /></template>
  </RecordLead>

  <DayDialog
    :open="renewing"
    :title="t('legal.document.renewal.record')"
    :action="t('app.save')"
    :label="t('legal.document.dueOn')"
    :body="t('legal.document.renewal.body')"
    :busy="busy"
    :refusals="refusals"
    @close="renewing = false"
    @chosen="record"
  />
</template>

<style scoped>
.line { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.acts:empty { display: none; }
</style>
