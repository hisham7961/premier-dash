<script setup>
/*
 * The budgets of an office: those in force with what is left of them, those that wait to be approved, those of
 * before, and how one is asked for. An approval is given to what was read: its fingerprint goes along.
 */
import { computed } from 'vue';
import ActForm from '../../../components/legal/ActForm.vue';
import BudgetCard from '../../../components/workforce/cost/BudgetCard.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { budgetFields, budgetSays, inBoxes } from '../../../lib/workforce/cost.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const api = useWorkforceApi();
const budgets = useWorkforceResource((ask) => ask('/costs/budgets'));
const now = computed(() => budgets.data.value?.data ?? null);
const { spec, opening, ask, close } = useDialog();
const say = (key, words) => t(`workforce.cost.budgets.${key}`, words);

const mayAsk = computed(() => now.value?.may.includes('ask') ?? false);
/** Whoever may approve what they ask for does both in one step. */
const how = computed(() => (now.value?.may.includes('ask_and_approve') ? { to: '/costs/budgets/now', words: 'now', said: 'set' } : { to: '/costs/budgets', words: 'ask', said: 'asked' }));

/** @param {object|null} before the budget a new one takes the place of */
const begin = (before = null) => ask(async () => {
    const { data } = await api.get('/costs/budgets/choices');
    const { to, words, said } = how.value;

    return {
        title: before ? say('changeTitle', { name: asWritten(inLocale(before, 'name', locale.value)) }) : say(words),
        body: [say(`${words}Body`), before ? say('changeBody') : null].filter(Boolean).join(' '),
        action: say(`${words}Act`), said: say(said), size: 'lg',
        fields: budgetFields(data, t, locale.value), held: before ? inBoxes(before) : {},
        send: (body) => api.post(to, budgetSays(body)),
    };
}, before ? `change ${before.id}` : 'begin');

const DANGER = ['refuse', 'end'];
function act(what, budget) {
    if (what === 'change') return begin(budget);

    return ask({
        title: say(`${what}Title`), body: [say(`${what}Body`), what === 'approve' ? say('moved') : null].filter(Boolean).join(' '), action: say(what), said: say(`done.${what}`), danger: DANGER.includes(what),
        fields: ['approve', 'refuse'].includes(what) ? [{ key: 'note', type: 'long', label: say('note'), wide: true }] : [],
        about: budget,
        send: (body) => api.post(`/costs/budgets/${budget.id}/${what}`, { ...body, ...(['approve', 'refuse'].includes(what) ? { digest: budget.approval.digest } : {}) }),
    });
}

/** Refused because it was changed or answered meanwhile: what stands now is read behind the dialog. */
async function send(body) {
    try {
        return await spec.value.send(body);
    } catch (error) {
        if (error?.payload?.problems?.some((one) => ['state_moved', 'not_waiting', 'not_in_force'].includes(one))) budgets.load();
        throw error;
    }
}
</script>

<template>
  <WorkforcePage :title="t('workforce.cost.pages.cost')" :subtitle="say('subtitle')">
    <template v-if="mayAsk" #actions><UiButton variant="primary" :loading="opening === 'begin'" @click="begin()">{{ say(how.words) }}</UiButton></template>
    <CostTabs />
    <ResourceState :resource="budgets" :rows="5">
      <div v-if="now" class="parts">
        <WorkforceRegion v-if="now.waiting.length > 0" :title="say('waiting')">
          <ul class="rows"><BudgetCard v-for="one in now.waiting" :key="one.id" :budget="one" @act="(what) => act(what, one)" /></ul>
        </WorkforceRegion>
        <WorkforceRegion :title="say('inForce')" :is-empty="() => now.in_force.length === 0" :empty="say('none')">
          <ul class="rows"><BudgetCard v-for="one in now.in_force" :key="one.id" :budget="one" :may-change="mayAsk" :opening="opening" @act="(what) => act(what, one)" /></ul>
        </WorkforceRegion>
        <FoldedPart v-if="now.before.length > 0" :label="say('before')">
          <ul class="rows"><BudgetCard v-for="one in now.before" :key="one.id" :budget="one" /></ul>
        </FoldedPart>
      </div>
    </ResourceState>

    <ActForm
      v-if="spec" open :title="spec.title" :body="spec.body" :action="spec.action" :size="spec.size ?? 'md'" :danger="spec.danger ?? false" :fields="spec.fields" :held="spec.held ?? {}"
      :said="spec.said" :send="send" @close="close" @done="budgets.load()"
    >
      <template v-if="spec.about" #aside><BudgetCard :budget="spec.about" plain /></template>
    </ActForm>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: 24px; }
.parts > * { min-width: 0; }
.rows { margin: 0; padding: 0; list-style: none; }
</style>
