<script setup>
/*
 * The budgets of an office: what is left of those in force on one measure against the month, the one that waits for a yes beside them, what
 * each allows behind its name, those of before, and how one is asked for. An approval is given to what was read: its fingerprint goes along.
 */
import { computed } from 'vue';
import ActForm from '../../../components/legal/ActForm.vue';
import BudgetCard from '../../../components/workforce/cost/BudgetCard.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LimitsDrawn from '../../../components/workforce/cost/LimitsDrawn.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Tile from '../../../components/layout/Tile.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { budgetFields, budgetSays, inBoxes, listed, written } from '../../../lib/workforce/cost.js';
import { onSignal } from '../../../lib/signal.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const api = useWorkforceApi();
const budgets = useWorkforceResource((ask) => ask('/costs/budgets'));
const now = computed(() => budgets.data.value?.data ?? null);
const { spec, opening, ask, close } = useDialog();
const say = (key, words) => t(`workforce.cost.budgets.${key}`, words);

/** What is left of every budget in force, each by its own name, on one measure. */
const standing = computed(() => now.value.in_force.flatMap((budget) => budget.standing.map((one) => ({ ...one, budget: budget.id, name: budget.name, name_ar: budget.name_ar }))));
/** What the whole office may spend in a month is the measure of a budget that waits for its yes. */
const ofOffice = computed(() => now.value.in_force.find(({ scope }) => scope === 'office')?.in_dollars.month ?? null);
const amountOf = ({ money, currency }) => listed(['month', 'day', 'run'].filter((window) => money[window] !== null).map((window) => say('amount', { amount: written(money[window], currency, locale.value), window: t(`workforce.cost.windows.${window}`) })), locale.value) || null;
/** Lime is for whoever can say yes to one of them now. */
const mayDecide = computed(() => now.value.waiting.some(({ may }) => may.includes('approve')));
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
  <WorkforcePage :title="t('workforce.cost.pages.budgets')" :subtitle="say('subtitle')">
    <template v-if="mayAsk" #actions><UiButton variant="primary" :loading="opening === 'begin'" @click="begin()">{{ say(how.words) }}</UiButton></template>
    <CostTabs />
    <ResourceState :resource="budgets" :rows="5">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[200, 208]" @retry="again" /></template>
      <div v-if="now" class="parts">
        <Gripping v-if="now.in_force.length > 0" :form="now.waiting.length > 0 ? 'step' : 'plain'" beside-first>
          <template #lead="{ grips }"><Tile rank="lead" :title="say('inForce')" :grips="grips">
            <LimitsDrawn :limits="standing" />
          </Tile></template>
          <template v-if="now.waiting.length > 0" #beside="{ grips }"><Tile v-bind="onSignal(mayDecide)" :title="say('waiting')" :grips="grips">
            <ul class="rows rows--wait"><BudgetCard v-for="one in now.waiting" :key="one.id" :budget="one" :office="one.scope === 'office' ? null : ofOffice" told @act="(what) => act(what, one)" /></ul>
          </Tile></template>
        </Gripping>
        <template v-else>
          <Tile v-if="now.waiting.length > 0" v-bind="onSignal(mayDecide)" :title="say('waiting')"><ul class="rows rows--wait"><BudgetCard v-for="one in now.waiting" :key="one.id" :budget="one" :office="one.scope === 'office' ? null : ofOffice" told @act="(what) => act(what, one)" /></ul></Tile>
          <WorkforceRegion :title="say('inForce')" :is-empty="() => true" :empty="say('none')" />
        </template>
        <!-- What each of them allows, whom it pays and who decided it: opened where one is to be changed. -->
        <ul v-if="now.in_force.length > 0" class="terms"><li v-for="one in now.in_force" :key="one.id"><FoldedPart :label="inLocale(one, 'name', locale)" :says="amountOf(one)">
          <BudgetCard :budget="one" told named :may-change="mayAsk" :opening="opening" @act="(what) => act(what, one)" />
        </FoldedPart></li></ul>
        <FoldedPart v-if="now.before.length > 0" :label="say('before')">
          <ul class="rows"><BudgetCard v-for="one in now.before" :key="one.id" :budget="one" /></ul>
        </FoldedPart>
      </div>
    </ResourceState>

    <ActForm
      v-if="spec" open :title="spec.title" :body="spec.body" :action="spec.action" :size="spec.size ?? 'md'" :danger="spec.danger ?? false" :fields="spec.fields" :held="spec.held ?? {}"
      :said="spec.said" :send="send" @close="close" @done="budgets.load()"
    >
      <BudgetCard v-if="spec.about" :budget="spec.about" plain />
    </ActForm>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-4); }
.terms { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.parts > * { min-width: 0; }
.rows { margin: 0; padding: 0; list-style: none; }
.rows--wait { display: flex; flex: 1 1 auto; flex-direction: column; }
</style>
