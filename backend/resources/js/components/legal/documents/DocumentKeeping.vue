<script setup>
/*
 * How long a file is kept, and the hold that stops anything from removing it.
 *
 * Both cost an authority of their own. A reader without it is told where things stand.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import DayDialog from './DayDialog.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/legalWords.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, act, forget, mayFile, mayKeep } = useDocumentActs(props, emit);

const day = (value) => formatDate(value, locale.value);
const lines = computed(() => {
    const paper = props.document;
    const until = paper.retain_until
        ? t(`legal.document.keep.${paper.removal_waits_for ? `waits.${paper.removal_waits_for}` : 'until'}`, { date: day(paper.retain_until) })
        : t('legal.document.keep.none');

    return [
        paper.legal_hold && t('legal.document.keep.held', { date: day(paper.legal_hold_at) }),
        paper.legal_hold && t(paper.legal_hold_reason_withheld ? 'legal.document.keep.heldByOnly' : 'legal.document.keep.heldBy', {
            who: named(paper.legal_hold_by), reason: named(paper.legal_hold_reason),
        }),
        paper.bytes_discarded_at ? t('legal.document.keep.removed', { date: day(paper.bytes_discarded_at) }) : until,
    ].filter(Boolean);
});

/** What each hold that has ended was for, and what ended it. Why it is withheld is said once. */
const past = computed(() => props.document.past_holds.map(({ placed, lifted, ended_at: ended }) => {
    const said = (words, { by, reason }) => t(`legal.document.keep.${words}`, { who: named(by), reason: named(reason) });
    const why = placed.reason_withheld ? 'heldByOnly' : placed.reason ? 'heldBy' : 'placedOnly';

    return {
        when: t('legal.document.keep.heldFrom', { from: day(placed.at), to: day(ended) }),
        lines: [said(why, placed), lifted ? said(lifted.reason ? 'liftedBy' : 'liftedOnly', lifted) : t('legal.document.keep.replaced')],
    };
}));

/** hold | lift | retire while its dialog is open; `date` for the day the file is kept until. */
const asking = ref(null);
const reason = ref('');
const asks = computed(() => ({
    hold: { title: 'legal.document.keep.hold', act: 'hold', payload: () => ({ legal_hold: true, reason: reason.value.trim() }) },
    // Lifting it can cost the file the same night, which has to be said before and not after.
    lift: { title: 'legal.document.keep.lift', body: props.document.removal_waits_for === 'hold' ? isolateFigures(t('legal.document.keep.liftBody', { date: day(props.document.retain_until) })) : null, act: 'hold', payload: () => ({ legal_hold: false, reason: reason.value.trim() }) },
    retire: { title: 'legal.document.keep.retire', body: t('legal.document.keep.retireBody'), act: 'retirement', payload: () => ({ reason: reason.value.trim() }) },
}));
const ask = computed(() => asks.value[asking.value] ?? null);

function open(what) {
    forget();
    reason.value = '';
    asking.value = what;
}
async function done() {
    if (await act(ask.value.act, ask.value.payload())) asking.value = null;
}
async function keepUntil(date) {
    if (await act('retention', { retain_until: date })) asking.value = null;
}
</script>

<template>
  <PageSection :title="t('legal.document.keep.title')">
    <p v-for="line in lines" :key="line" class="line">{{ isolateFigures(line) }}</p>
    <details v-if="past.length > 0" class="past">
      <summary>{{ t('legal.document.keep.pastHolds') }}</summary>
      <ol>
        <li v-for="(hold, index) in past" :key="index">
          <p class="past__when">{{ isolateFigures(hold.when) }}</p>
          <p v-for="line in hold.lines" :key="line">{{ line }}</p>
        </li>
      </ol>
    </details>
    <div class="acts">
      <template v-if="mayKeep">
        <UiButton v-if="document.legal_hold || !document.bytes_discarded_at" size="sm" variant="secondary" @click="open(document.legal_hold ? 'lift' : 'hold')">
          {{ t(document.legal_hold ? 'legal.document.keep.lift' : 'legal.document.keep.hold') }}
        </UiButton>
        <template v-if="!document.bytes_discarded_at">
          <UiButton size="sm" variant="ghost" @click="open('date')">{{ t('legal.document.keep.set') }}</UiButton>
          <UiButton v-if="document.retain_until" size="sm" variant="ghost" :loading="busy && asking === null" @click="keepUntil(null)">{{ t('legal.document.keep.clear') }}</UiButton>
        </template>
      </template>
      <UiButton v-if="mayFile && document.state === 'active'" size="sm" variant="ghost" @click="open('retire')">{{ t('legal.document.keep.retire') }}</UiButton>
    </div>
    <RefusalNote v-if="asking === null" :reasons="refusals" />
  </PageSection>

  <ActDialog
    :open="ask !== null"
    :title="ask ? t(ask.title) : ''"
    :action="ask ? t(ask.title) : ''"
    :body="ask?.body ?? null"
    size="sm"
    :busy="busy"
    :refusals="refusals"
    :disabled="reason.trim() === ''"
    @close="asking = null"
    @done="done"
  >
    <UiField :label="t('legal.document.keep.reason')" for-id="keep-reason">
      <UiInput id="keep-reason" v-model="reason" dir="auto" />
    </UiField>
  </ActDialog>

  <DayDialog
    :open="asking === 'date'"
    :title="t('legal.document.keep.title')"
    :action="t('app.save')"
    :label="t('legal.document.keep.date')"
    :day="document.retain_until"
    :busy="busy"
    :refusals="refusals"
    @close="asking = null"
    @chosen="keepUntil"
  />
</template>

<style scoped>
.line { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.past { font-size: var(--type-1); line-height: var(--leading-body); }
.past summary { padding-block: var(--space-1); font-weight: 500; color: var(--text); cursor: pointer; }
.past ol { margin: 0; padding: 0; list-style: none; }
.past li { padding-block: var(--space-2); color: var(--text-muted); border-block-end: 1px solid var(--border); overflow-wrap: anywhere; }
.past li:last-child { border-block-end: 0; }
.past p { margin: 0; }
.past .past__when { color: var(--text); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.acts:empty { display: none; }
</style>
