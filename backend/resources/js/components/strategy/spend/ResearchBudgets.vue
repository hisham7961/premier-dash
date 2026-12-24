<script setup>
/* The budgets of a company: those that hold, those that wait for an answer, those of before, and how one is asked for. */
import { computed, ref } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import BudgetRow from './BudgetRow.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { budgetFields, budgetSays } from '../../../lib/strategy/spend.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** `{ in_force, waiting, earlier }`. */
    budgets: { type: Object, required: true },
    choices: { type: Object, required: true },
    may: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const api = useStrategyApi();

const fields = computed(() => budgetFields(props.choices, t, (one) => inLocale(one, 'name', locale.value)));
/** `ask`, or `now` where an owner approves it in the same step. */
const asking = ref(null);
const form = computed(() => ({
    ask: { title: 'askTitle', body: 'askBody', action: 'ask', said: 'asked', to: '/budgets' },
    now: { title: 'nowTitle', body: 'nowBody', action: 'now', said: 'nowDone', to: '/budgets/now' },
}[asking.value ?? 'ask']));

const act = ref(null);
const ACTS = {
    approve: { said: 'done', fields: ['note'] }, refuse: { said: 'done', fields: ['note'], danger: true },
    withdraw: { words: 'takeBack', said: 'done', fields: [] }, end: { said: 'done', fields: [], danger: true },
};
const chosen = computed(() => (act.value === null ? null : { ...ACTS[act.value.what], words: ACTS[act.value.what].words ?? act.value.what, ...act.value }));
const notes = computed(() => (chosen.value?.fields ?? []).map((key) => ({ key, type: 'long', label: t(`strategy.spend.budgets.${key}`), wide: true })));
const send = (body) => api.post(`/budgets/${chosen.value.budget.id}/${chosen.value.what}`, { ...body, ...(chosen.value.budget.approval ? { digest: chosen.value.budget.approval.digest } : {}) });
</script>

<template>
  <PageSection :title="t('strategy.spend.budgets.title')">
    <template #actions>
      <UiButton v-if="may.manage && may.at_once" variant="primary" size="sm" @click="asking = 'now'">{{ t('strategy.spend.budgets.nowTitle') }}</UiButton>
      <UiButton v-else-if="may.manage" variant="primary" size="sm" @click="asking = 'ask'">{{ t('strategy.spend.budgets.ask') }}</UiButton>
    </template>

    <NothingYet v-if="budgets.in_force.length + budgets.waiting.length === 0" :text="t('strategy.spend.budgets.none')" />
    <ul v-else class="rows">
      <BudgetRow v-for="one in [...budgets.waiting, ...budgets.in_force]" :key="one.id" :budget="one" :sources="choices.sources" :may-manage="may.manage" @act="act = { what: $event, budget: one }" />
    </ul>
    <FoldedPart v-if="budgets.earlier.length > 0" :label="t('strategy.spend.budgets.earlier')">
      <ul class="rows"><BudgetRow v-for="one in budgets.earlier" :key="one.id" :budget="one" :sources="choices.sources" /></ul>
    </FoldedPart>

    <ActForm
      :open="asking !== null" size="lg" :title="t(`strategy.spend.budgets.${form.title}`)" :body="t(`strategy.spend.budgets.${form.body}`)" :action="t(`strategy.spend.budgets.${form.action}`)"
      :fields="fields" :send="(body) => api.post(form.to, budgetSays(body))" :said="t(`strategy.spend.budgets.${form.said}`)" @close="asking = null" @done="emit('changed')"
    />
    <ActForm
      v-if="chosen" open :title="t(`strategy.spend.budgets.${chosen.words}Title`)" :body="t(`strategy.spend.budgets.${chosen.words}Body`)" :action="t(`strategy.spend.budgets.${chosen.words}`)"
      :danger="chosen.danger ?? false" :fields="notes" :send="send" :said="t(`strategy.spend.budgets.${chosen.said}`)" @close="act = null" @done="emit('changed')"
    >
      <template #aside><BudgetRow :budget="chosen.budget" :sources="choices.sources" plain /></template>
    </ActForm>
  </PageSection>
</template>

<style scoped>
.rows { list-style: none; margin: 0; padding: 0; }
</style>
