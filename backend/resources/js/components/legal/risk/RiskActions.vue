<script setup>
/*
 * What is being done about a risk: each piece of work, who has it, and by when.
 *
 * The day somebody promised and the day the law gives are two dates, and a promise that falls after
 * the law's day says so.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../ActForm.vue';
import HandOn from '../work/HandOn.vue';
import UiButton from '../../UiButton.vue';
import { legalWork, risks as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { calledApart } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { choices, nameIn } from '../../../lib/legalRisk.js';
import { noDeadlineOf } from '../../../lib/legalWork.js';
import { isolateFigures } from '../../figureText.js';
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

const by = (one) => (one.target_on ? t('legal.risk.work.byDate', { date: formatDate(one.target_on, locale.value) }) : t('legal.risk.work.noDate'));
</script>

<template>
  <div>
    <p v-if="work.length === 0" class="none">{{ t('legal.risk.work.none') }}</p>
    <p v-else-if="noDeadline" class="none why">{{ t(`legal.shared.noDeadline.${noDeadline}`) }}</p>
    <ul v-if="work.length > 0" class="work">
      <li v-for="one in work" :key="one.id" class="work__one" :class="{ 'work__one--over': !one.is_live }">
        <div class="work__what">
          <p class="work__title">{{ nameIn(one.title ?? t('legal.risk.titleWithheld')) }}</p>
          <p v-if="one.detail" class="work__quiet">{{ nameIn(one.detail) }}</p>
          <p v-if="one.blocked_reason" class="work__held">{{ nameIn(one.blocked_reason) }}</p>
        </div>
        <div class="work__who">
          <p><bdi>{{ one.responsible ?? t('legal.risk.unassigned') }}</bdi></p>
          <p class="work__quiet">{{ isolateFigures(by(one)) }}</p>
          <p v-if="one.is_live && one.target_misses_the_deadline" class="work__late">{{ t('legal.risk.work.afterTheLaw') }}</p>
        </div>
        <div class="work__state">
          <p>{{ isolateFigures(standing(one)) }}</p>
          <button v-if="mayWrite && one.is_live" type="button" class="work__move" @click="moving = one">{{ t('legal.risk.work.change') }}</button>
          <HandOn :work="one.hand_on" :title="one.title" @done="emit('changed')" />
        </div>
      </li>
    </ul>
    <UiButton v-if="mayWrite && !risk.is_closed" variant="secondary" class="add" @click="adding = true">{{ t('legal.risk.work.add') }}</UiButton>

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
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.why { margin-block-end: var(--space-2); font-size: var(--type-1); }
.work {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.work__one {
    display: grid;
    gap: var(--space-2) var(--space-5);
    padding: var(--space-3) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.work__one + .work__one { border-block-start: 1px solid var(--border); }
.work__one--over .work__title { font-weight: 400; color: var(--text-muted); }
.work p { margin: 0; overflow-wrap: anywhere; }
.work__title { font-weight: 500; color: var(--text); }
.work__quiet { font-size: var(--type-1); color: var(--text-muted); }
.work__held { font-size: var(--type-1); color: var(--warning-text); }
.work__late { font-size: var(--type-1); font-weight: 500; color: var(--danger-text); }
.work__move {
    padding: var(--space-1) 0;
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--brand-ink);
    background: none;
    border: 0;
    cursor: pointer;
}
.work__move:hover { text-decoration: underline; }
.add { margin-block-start: var(--space-3); }
@media (min-width: 720px) {
    .work__one { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 0.8fr); }
}
</style>
