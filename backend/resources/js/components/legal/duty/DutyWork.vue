<script setup>
/*
 * Who has a duty in hand, each piece of work on it and who does that, and who was asked to step in.
 *
 * None of it changes the status. A person saying that a return was handed in is not the receipt.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import FactList from '../FactList.vue';
import HandOver from '../work/HandOver.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { duties as api, legalWork } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useResource } from '../../../composables/useResource.js';
import { asWritten, calledApart } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, optionsOf } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    duty: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();

const closed = computed(() => props.duty.lifecycle_state === 'closed');

const facts = computed(() => [
    {
        key: 'owner',
        label: t('legal.duty.heldBy'),
        value: props.duty.owner ?? t('legal.duty.nobody'),
        note: props.duty.given_by && isolateFigures(t('legal.duty.givenBy', { name: asWritten(props.duty.given_by), date: formatDate(props.duty.given_at, locale.value) })),
    },
    { key: 'closed', label: t('legal.duty.stages.closed'), value: props.duty.closure_reason },
]);

/* ── The work on it ────────────────────────────────────────────────────────────────────── */

const titleOf = (one) => one.title ?? t('legal.calendar.withheld');
const whoAndWhen = (one) => inOneLine([
    one.name ? asWritten(one.name) : t('legal.duty.work.unheld'),
    one.target_on && t('legal.duty.work.by', { date: formatDate(one.target_on, locale.value) }),
], locale.value);

const handing = ref(null);
const work = computed(() => handing.value && { id: handing.value.task_id, kind: handing.value.kind, entity: props.duty.legal_entity_id, title: handing.value.title, holder: handing.value.assigned_to });
function handed() {
    handing.value = null;
    emit('changed');
}

function askedIn(row) {
    const date = formatDate(row.raised_at, locale.value);

    return row.raised_by
        ? t('legal.duty.work.asked', { from: asWritten(row.raised_by), to: asWritten(row.raised_to), date })
        : t('legal.duty.work.askedByItself', { to: asWritten(row.raised_to), date });
}
const isMine = (row) => row.answered_at === null && row.raised_to_id === auth.user?.id;

/* ── Handing it on ─────────────────────────────────────────────────────────────────────── */

const people = useResource((signal) => legalWork.holders({ kind: 'obligation_filing', entity: props.duty.legal_entity_id }, signal));
const doing = ref(null);

function start(act, row = null) {
    if (['give', 'stepIn'].includes(act) && people.data.value === null) people.load();
    doing.value = { act, row };
}

/** What a person may say has happened. Giving it to somebody is an act of its own. */
const steps = computed(() => props.duty.next_steps.filter((step) => step !== 'assigned'));

const form = computed(() => {
    const { act, row } = doing.value ?? {};
    const id = props.duty.id;
    const who = (key) => ({ key, type: 'choice', label: t('legal.duty.work.to'), options: (people.data.value?.data ?? []).map((person) => ({ value: person.id, label: calledApart(person) })), required: true });
    const note = { key: 'note', type: 'long', label: t('legal.duty.work.note') };
    const reason = { key: 'reason', type: 'long', label: t('legal.duty.evidence.reason'), required: true };

    return {
        give: { action: t('legal.duty.work.give'), fields: [who('owner_id'), note], send: (body) => api.assign(id, body) },
        move: { action: t('app.save'), body: t('legal.duty.work.moveBody'), fields: [{ key: 'lifecycle_state', type: 'choice', label: t('legal.duty.work.stage'), options: optionsOf(steps.value, t, 'legal.duty.stages'), required: true }, note], send: (body) => api.progress(id, body) },
        stepIn: { action: t('legal.duty.work.ask'), body: t('legal.duty.work.stepInBody'), fields: [who('raised_to'), reason], send: (body) => api.escalate(id, body) },
        close: { action: t('legal.duty.work.close'), body: t('legal.duty.work.closeBody'), danger: true, fields: [reason], send: (body) => api.close(id, body) },
        answer: { action: t('legal.duty.work.answer'), body: t('legal.duty.work.answerBody'), fields: [note], send: (body) => api.answer(id, row.id, body) },
    }[act] ?? null;
});
</script>

<template>
  <PageSection :title="t('legal.duty.work.title')">
    <div class="boxed">
      <FactList :facts="facts" />
      <ul v-if="duty.assignees.length > 0" class="calls">
        <li v-for="one in duty.assignees" :key="one.task_id" class="call">
          <div class="call__what">
            <p class="call__who"><bdi>{{ titleOf(one) }}</bdi></p>
            <p class="call__quiet">{{ isolateFigures(whoAndWhen(one)) }}</p>
          </div>
          <UiButton
            v-if="one.may_hand_on"
            size="sm"
            variant="secondary"
            :aria-label="t('legal.inbox.stepOn', { step: t(one.name ? 'legal.handOver.act' : 'legal.duty.work.give'), what: titleOf(one) })"
            @click="handing = one"
          >{{ t(one.name ? 'legal.handOver.act' : 'legal.duty.work.give') }}</UiButton>
        </li>
      </ul>
      <ul v-if="duty.escalations.length > 0" class="calls">
        <li v-for="row in duty.escalations" :key="row.id" class="call">
          <div class="call__what">
            <p class="call__who">{{ isolateFigures(askedIn(row)) }}</p>
            <p v-if="row.reason" class="call__quiet"><bdi>{{ row.reason }}</bdi></p>
            <p v-if="row.answered_at" class="call__quiet">{{ isolateFigures(t('legal.duty.work.answered', { name: asWritten(row.answered_by), date: formatDate(row.answered_at, locale) })) }}</p>
          </div>
          <UiButton v-if="isMine(row)" size="sm" @click="start('answer', row)">{{ t('legal.duty.work.answer') }}</UiButton>
        </li>
      </ul>
      <div v-if="mayWrite && !closed" class="acts">
        <UiButton variant="secondary" size="sm" @click="start('give')">{{ t('legal.duty.work.give') }}</UiButton>
        <UiButton v-if="steps.length > 0" variant="secondary" size="sm" @click="start('move')">{{ t('legal.duty.work.move') }}</UiButton>
        <UiButton variant="secondary" size="sm" @click="start('stepIn')">{{ t('legal.duty.work.stepIn') }}</UiButton>
        <UiButton variant="ghost" size="sm" @click="start('close')">{{ t('legal.duty.work.close') }}</UiButton>
      </div>
    </div>
    <ActForm v-if="form" open :title="t(`legal.duty.work.${doing.act}`)" v-bind="form" @close="doing = null" @done="emit('changed')" />
    <HandOver :work="work" @close="handing = null" @done="handed" />
  </PageSection>
</template>

<style scoped>
.boxed {
    padding: var(--space-2) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.calls { margin: 0; padding: 0; list-style: none; border-block-start: 1px solid var(--border); }
.call { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-5); padding-block: var(--space-3); }
.call + .call { border-block-start: 1px solid var(--border); }
.call__what { flex: 1 1 20rem; min-width: 0; }
.call__what p { margin: 0; }
.call__who { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.call__quiet { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block: var(--space-3) var(--space-2); border-block-start: 1px solid var(--border); }
</style>
