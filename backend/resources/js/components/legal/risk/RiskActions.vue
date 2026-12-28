<script setup>
/*
 * What is being done about a risk: each piece of work, who has it, and by when.
 *
 * The day somebody promised and the day the law gives are two dates, and a promise that falls after
 * the law's day says so.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../ActForm.vue';
import DueDay from '../DueDay.vue';
import HandOn from '../work/HandOn.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { legalWork, risks as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { calledApart } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { choices, nameIn } from '../../../lib/legalRisk.js';
import { noDeadlineOf } from '../../../lib/legalWork.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risk: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();

const adding = ref(false);
const moving = ref(null);
const people = useResource((signal) => legalWork.holders({ kind: 'risk_corrective_action', entity: props.risk.legal_entity_id }, signal));
watch(adding, (open) => { if (open) people.load(); });

const work = computed(() => props.risk.corrective_actions);
/** They are all about this risk, so why the law gives no day is said once. */
const noDeadline = computed(() => work.value.filter((one) => one.is_live).map(noDeadlineOf).find(Boolean));

const newFields = computed(() => [
    { key: 'title', type: 'text', label: t('legal.risk.work.what'), required: true, wide: true },
    { key: 'responsible_user_id', type: 'choice', label: t('legal.risk.work.who'), options: (people.data.value?.data ?? []).map((person) => ({ value: person.id, label: calledApart(person) })), required: true },
    { key: 'target_on', type: 'date', label: t('legal.risk.work.by') },
    { key: 'detail', type: 'long', label: t('legal.risk.work.detail') },
]);

const moveFields = computed(() => [
    { key: 'state', type: 'choice', label: t('legal.risk.work.state'), options: choices(['open', 'in_progress', 'blocked', 'done', 'cancelled'], t, 'legal.risk.actionState'), required: true },
    { key: 'percent', type: 'number', label: t('legal.risk.work.percent'), when: (values) => values.state === 'in_progress' },
    { key: 'reason', type: 'long', label: t('legal.risk.work.reason'), required: true, when: (values) => values.state === 'blocked' },
]);

function standing(one) {
    const words = t(`legal.risk.actionState.${one.state}`);

    return one.state === 'in_progress' && one.percent !== null
        ? t('legal.risk.work.soFar', { state: words, percent: `${formatNumber(one.percent, { locale: locale.value })}%` })
        : words;
}

const rows = computed(() => work.value.map((one) => ({
    key: one.id,
    one,
    name: nameIn(one.title ?? t('legal.risk.titleWithheld')),
    about: [
        [standing(one), one.responsible ?? t('legal.risk.unassigned')].join(locale.value === 'ar' ? '، ' : ', '),
        one.detail && nameIn(one.detail),
        one.blocked_reason && { text: nameIn(one.blocked_reason), tone: 'danger' },
        one.is_live && one.target_misses_the_deadline && { text: t('legal.risk.work.afterTheLaw'), tone: 'danger' },
    ],
})));
</script>

<template>
  <div class="work">
    <p v-if="work.length === 0" class="note">{{ t('legal.risk.work.none') }}</p>
    <RowList v-else :rows="rows" bare>
      <template #aside="{ row }">
        <DueDay :on="row.one.target_on" :over="!row.one.is_live">{{ t('legal.risk.work.noDate') }}</DueDay>
      </template>
      <template #acts="{ row }">
        <UiButton v-if="mayWrite && row.one.is_live" size="sm" variant="ghost" :aria-label="`${t('legal.risk.work.change')}: ${row.name}`" @click="moving = row.one">{{ t('legal.risk.work.change') }}</UiButton>
        <HandOn :work="row.one.hand_on" :title="row.one.title" @done="emit('changed')" />
      </template>
    </RowList>
    <p v-if="noDeadline" class="note">{{ t(`legal.shared.noDeadline.${noDeadline}`) }}</p>
    <UiButton v-if="mayWrite && !risk.is_closed" variant="secondary" size="sm" class="add" @click="adding = true">{{ t('legal.risk.work.add') }}</UiButton>

    <ActForm
      :open="adding"
      :title="t('legal.risk.work.add')"
      :action="t('legal.risk.work.give')"
      :fields="newFields"
      :send="(body) => api.openAction(risk.legal_entity_id, risk.id, body)"
      :said="t('legal.risk.work.given')"
      @close="adding = false"
      @done="emit('changed')"
    />
    <ActForm
      :open="moving !== null"
      :title="moving?.title ?? t('legal.risk.work.change')"
      :action="t('app.save')"
      :fields="moveFields"
      :held="moving ? { state: moving.state, percent: moving.percent ?? '', reason: moving.blocked_reason ?? '' } : {}"
      :send="(body) => api.moveAction(risk.legal_entity_id, risk.id, moving.id, body)"
      @close="moving = null"
      @done="emit('changed')"
    />
  </div>
</template>

<style scoped>
.work { display: grid; gap: var(--space-3); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.add { justify-self: start; }
</style>
