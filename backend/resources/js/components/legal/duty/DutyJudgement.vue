<script setup>
/*
 * A status a person asked for in place of the one worked out from the record.
 *
 * It needs a reason and somebody's approval, it can never say that a duty was met, and it falls away
 * by itself when the worked-out status changes.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import RowList from '../RowList.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { duties as api } from '../../../api/endpoints.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, optionsOf, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    duty: { type: Object, required: true },
    meta: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
    mayApprove: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();

const LIVE = ['awaiting', 'in_force'];
const live = computed(() => props.duty.overrides.some(({ state }) => LIVE.includes(state)));
const mayAsk = computed(() => props.mayWrite && !live.value && props.duty.lifecycle_state !== 'closed' && props.duty.applicability !== 'no');

const TONES = { awaiting: 'info', in_force: 'warning' };
const word = (status) => t(`legal.status.${status}`);

const actsOn = ({ state }) => ({
    awaiting: [...(props.mayApprove ? ['approve'] : []), ...(props.mayWrite ? ['reject'] : [])],
    in_force: props.mayWrite ? ['end'] : [],
}[state] ?? []);

const rows = computed(() => props.duty.overrides.map((row) => ({
    key: row.id,
    row,
    name: t('legal.duty.judgement.instead', { status: word(row.status), before: word(row.overridden_from) }),
    quote: row.reason,
    state: t(`legal.duty.judgement.state.${row.state}`),
    tone: TONES[row.state] ?? 'neutral',
    about: [
        inOneLine([
            t('legal.duty.judgement.askedBy', { name: asWritten(row.requested_by), date: formatDate(row.requested_at, locale.value) }),
            row.decided_by && t('legal.duty.evidence.decidedBy', { name: asWritten(row.decided_by), date: formatDate(row.decided_at, locale.value) }),
        ], locale.value),
        row.until && LIVE.includes(row.state) && t('legal.duty.judgedUntil', { date: formatDate(row.until, locale.value) }),
        row.ended_because && t(`legal.duty.judgement.ended.${row.ended_because}`),
    ],
})));

/** What is under way: asking for one, or deciding on one that was asked for. */
const doing = ref(null);

const form = computed(() => {
    const { act, row } = doing.value ?? {};
    if (!act) return null;

    if (act === 'ask') {
        return {
            title: t('legal.duty.judgement.ask'),
            action: t('legal.duty.judgement.send'),
            body: t('legal.duty.judgement.askBody'),
            fields: [
                { key: 'judged_as', type: 'choice', label: t('legal.duty.judgement.shouldRead'), options: optionsOf(props.meta.override_may_say.filter((status) => status !== props.duty.status.status), t, 'legal.status'), required: true },
                { key: 'until', type: 'date', label: t('legal.duty.judgement.until'), hint: t('legal.duty.judgement.untilHint') },
                { key: 'override_reason', type: 'long', label: t('legal.duty.judgement.why'), hint: t('legal.duty.judgement.whyHint'), required: true },
            ],
            send: (body) => api.judge(props.duty.id, body),
        };
    }

    return {
        title: t(`legal.duty.judgement.${act}`),
        action: t(`legal.duty.judgement.${act}`),
        body: act === 'approve' ? t('legal.duty.judgement.approveBody', { status: word(row.status) }) : null,
        fields: [act === 'approve'
            ? { key: 'note', type: 'long', label: t('legal.duty.evidence.note') }
            : { key: 'reason', type: 'long', label: t('legal.duty.evidence.reason'), required: true }],
        send: (body) => api.decideJudgement(props.duty.id, row.id, act, body),
    };
});
</script>

<template>
  <SheetPart :title="t('legal.duty.judgement.title')" :note="duty.overrides.length === 0 ? t('legal.duty.judgement.none') : null">
    <template v-if="mayAsk" #acts><UiButton variant="secondary" size="sm" @click="doing = { act: 'ask' }">{{ t('legal.duty.judgement.ask') }}</UiButton></template>
    <RowList v-if="rows.length > 0" :rows="rows" bare>
      <template #acts="{ row }">
        <UiButton v-for="act in actsOn(row.row)" :key="act" :variant="act === 'approve' ? 'primary' : 'secondary'" size="sm" @click="doing = { act, row: row.row }">{{ t(`legal.duty.judgement.${act}`) }}</UiButton>
      </template>
    </RowList>
    <ActForm v-if="form" open v-bind="form" :about="said(duty.title, locale)" :note="doing.row ? t('legal.duty.judgement.instead', { status: word(doing.row.status), before: word(doing.row.overridden_from) }) : null" @close="doing = null" @done="emit('changed')" />
  </SheetPart>
</template>
