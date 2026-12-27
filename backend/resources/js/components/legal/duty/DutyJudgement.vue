<script setup>
/*
 * A status a person asked for in place of the one worked out from the record.
 *
 * It needs a reason and somebody's approval, it can never say that a duty was met, and it falls away
 * by itself when the worked-out status changes.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { duties as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { comma, optionsOf } from '../../../lib/legalDuty.js';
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
  <PageSection :title="t('legal.duty.judgement.title')" :subtitle="duty.overrides.length === 0 ? t('legal.duty.judgement.none') : null">
    <template v-if="mayAsk" #actions>
      <UiButton variant="secondary" size="sm" @click="doing = { act: 'ask' }">{{ t('legal.duty.judgement.ask') }}</UiButton>
    </template>
    <ul v-if="duty.overrides.length > 0" class="asked">
      <li v-for="row in duty.overrides" :key="row.id" class="asked__one">
        <div class="asked__what">
          <p class="asked__name">
            {{ t('legal.duty.judgement.instead', { status: word(row.status), before: word(row.overridden_from) }) }}
            <StatusChip :tone="TONES[row.state] ?? 'neutral'" :label="t(`legal.duty.judgement.state.${row.state}`)" />
          </p>
          <p class="asked__reason"><bdi>{{ row.reason }}</bdi></p>
          <p class="asked__quiet">
            {{ isolateFigures(t('legal.duty.judgement.askedBy', { name: asWritten(row.requested_by), date: formatDate(row.requested_at, locale) })) }}<template v-if="row.decided_by">{{ comma(locale) }}{{ isolateFigures(t('legal.duty.evidence.decidedBy', { name: asWritten(row.decided_by), date: formatDate(row.decided_at, locale) })) }}</template>
          </p>
          <p v-if="row.until && LIVE.includes(row.state)" class="asked__quiet">{{ isolateFigures(t('legal.duty.judgedUntil', { date: formatDate(row.until, locale) })) }}</p>
          <p v-if="row.ended_because" class="asked__quiet">{{ t(`legal.duty.judgement.ended.${row.ended_because}`) }}</p>
        </div>
        <div v-if="actsOn(row).length > 0" class="asked__acts">
          <UiButton v-for="act in actsOn(row)" :key="act" :variant="act === 'approve' ? 'primary' : 'secondary'" size="sm" @click="doing = { act, row }">{{ t(`legal.duty.judgement.${act}`) }}</UiButton>
        </div>
      </li>
    </ul>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.asked {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.asked__one {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-2) var(--space-5);
    padding: var(--space-4) var(--space-4);
}
.asked__one + .asked__one { border-block-start: 1px solid var(--border); }
.asked__what { flex: 1 1 22rem; min-width: 0; }
.asked__what p { margin: 0; }
.asked__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.asked__reason { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.asked__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.asked__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
