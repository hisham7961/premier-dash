<script setup>
/*
 * The budgets of an office: what is left of those in force on one measure against the month, each open to what it allows, whom it pays and
 * who decided it, the one that waits for a yes beside them, those of before, and how one is asked for. An approval is given to what was read: its fingerprint goes along.
 */
import { computed } from 'vue';
import ActForm from '../../../components/legal/ActForm.vue';
import BudgetCard from '../../../components/workforce/cost/BudgetCard.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LimitsDrawn from '../../../components/workforce/cost/LimitsDrawn.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { comma, inLocale } from '../../../lib/bilingual.js';
import { budgetFields, budgetSays, inBoxes, listed, writtenLimit, written } from '../../../lib/workforce/cost.js';
import { onSignal } from '../../../lib/signal.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const api = useWorkforceApi();
const budgets = useWorkforceResource((ask) => ask('/costs/budgets'));
const now = computed(() => budgets.data.value?.data ?? null);
const { spec, opening, ask, close } = useDialog();
const say = (key, words) => t(`workforce.cost.budgets.${key}`, words);

const isDrawn = (one) => one.window === 'month' && one.share !== null && one.begins_again !== null;
/** What is left of every budget in force on one measure, and beside it only a limit that is near its end. The others open with their budget. */
const isSeen = (one) => isDrawn(one) || ['near', 'used_up'].includes(one.state);
const standing = computed(() => now.value.in_force.flatMap((budget) => budget.standing.filter(isSeen).map((one) => ({ ...one, budget: budget.id, name: budget.name, name_ar: budget.name_ar, opens: isDrawn(one) && one === budget.standing.find(isDrawn) }))));
const budgetOf = ({ budget }) => now.value.in_force.find(({ id }) => id === budget);
/** A budget with no share of a month to draw is a name with its amount, and opens like the others. */
const undrawn = computed(() => now.value.in_force.filter(({ standing: its }) => !its.some(isDrawn)));
/** The bar says the month in dollars and a limit under it the rest, so a budget given in another money says its own amounts still. */
const isCounted = ({ currency }) => currency === 'USD';
const quiet = (budget) => budget.standing.filter((one) => !isSeen(one));
/** What the whole office may spend in a month is the measure of a budget that waits for its yes. */
const ofOffice = computed(() => now.value.in_force.find(({ scope }) => scope === 'office')?.in_dollars.month ?? null);
const amountOf = ({ money, currency }) => listed(['month', 'day', 'run'].filter((window) => money[window] !== null).map((window) => say('amount', { amount: written(money[window], currency, locale.value), window: t(`workforce.cost.windows.${window}`) })), locale.value) || null;
/** Lime is for whoever can say yes to one of them now. */
const mayDecide = computed(() => now.value.waiting.some(({ may }) => may.includes('approve')));
const narrow = useNarrow();
/** In a hand a new budget is begun at the end of the page while one waits for its answer. */
const asksBelow = computed(() => narrow.value && (now.value?.waiting.length ?? 0) > 0);
const mayAsk = computed(() => now.value?.may.includes('ask') ?? false);
/** Whoever may approve what they ask for does both in one step. */
const how = computed(() => (now.value?.may.includes('ask_and_approve') ? { to: '/costs/budgets/now', words: 'now', said: 'set' } : { to: '/costs/budgets', words: 'ask', said: 'asked' }));

/** Whose a budget is stays as it is when it is changed, and waits with what is seldom told. */
const WHOSE = ['scope', 'target'];
/** What it allows now and what is left of the month, for whoever writes the new amount. */
const standsAt = (budget) => [say('nowIs', { amount: amountOf(budget) }), ...budget.standing.filter(isDrawn).slice(0, 1).map((one) => (one.state === 'used_up' ? t('workforce.cost.limits.overWord') : t('workforce.cost.limits.leftWord', { amount: writtenLimit(one, one.left, locale.value, tn) })))].join(comma(locale.value));
/** @param {object|null} before the budget a new one takes the place of */
const begin = (before = null) => ask(async () => {
    const { data } = await api.get('/costs/budgets/choices');
    const { to, words, said } = how.value;

    return {
        title: before ? say('changeThis') : say(words), names: before ? inLocale(before, 'name', locale.value) : null, note: before ? standsAt(before) : null,
        body: [say(`${words}Body`), before ? say('changeBody') : null].filter(Boolean).join(' '),
        action: say(`${words}Act`), said: say(said), size: 'lg',
        fields: budgetFields(data, t, locale.value).map((field) => (before && WHOSE.includes(field.key) ? { ...field, rest: 'held', start: inBoxes(before)[field.key] } : field)), held: before ? inBoxes(before) : {},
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
  <WorkforcePage parted :title="t('workforce.cost.pages.budgets')" :subtitle="say('subtitle')">
    <template v-if="mayAsk && !asksBelow" #actions><UiButton variant="primary" :loading="opening === 'begin'" @click="begin()">{{ say(how.words) }}</UiButton></template>
    <CostTabs />
    <ResourceState :resource="budgets" :rows="5">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[200, 208]" @retry="again" /></template>
      <div v-if="now" class="parts">
        <Gripping v-if="now.in_force.length > 0" :form="now.waiting.length > 0 ? 'step' : 'plain'" beside-first>
          <template #lead="{ grips }"><Tile rank="lead" :title="say('inForce')" :grips="grips">
            <LimitsDrawn v-if="standing.length > 0" :limits="standing">
              <template #more="{ limit }"><ul class="rows"><BudgetCard :budget="budgetOf(limit)" told named :counted="isCounted(budgetOf(limit))" :besides="quiet(budgetOf(limit))" :may-change="mayAsk" :opening="opening" @act="(what) => act(what, budgetOf(limit))" /></ul></template>
            </LimitsDrawn>
            <ul v-if="undrawn.length > 0" class="rows"><li v-for="one in undrawn" :key="one.id"><FoldedPart :label="inLocale(one, 'name', locale)" :says="amountOf(one)">
              <ul class="rows"><BudgetCard :budget="one" told named counted :besides="quiet(one)" :may-change="mayAsk" :opening="opening" @act="(what) => act(what, one)" /></ul>
            </FoldedPart></li></ul>
          </Tile></template>
          <template v-if="now.waiting.length > 0" #beside="{ grips }"><Tile v-bind="onSignal(mayDecide)" :title="say('waiting')" :grips="grips">
            <ul class="rows rows--wait"><BudgetCard v-for="one in now.waiting" :key="one.id" :budget="one" :office="one.scope === 'office' ? null : ofOffice" told @act="(what) => act(what, one)" /></ul>
          </Tile></template>
        </Gripping>
        <template v-else>
          <TileGrid v-if="now.waiting.length > 0"><Tile :wide="12" v-bind="onSignal(mayDecide)" :title="say('waiting')"><ul class="rows rows--wait"><BudgetCard v-for="one in now.waiting" :key="one.id" :budget="one" :office="one.scope === 'office' ? null : ofOffice" told @act="(what) => act(what, one)" /></ul></Tile></TileGrid>
          <NothingYet v-else leads :text="say('none')" />
          <WorkforceRegion v-if="now.waiting.length > 0" :title="say('inForce')" :is-empty="() => true" :empty="say('none')" />
        </template>
        <FoldedPart v-if="now.before.length > 0" :label="say('before')">
          <ul class="rows"><BudgetCard v-for="one in now.before" :key="one.id" :budget="one" /></ul>
        </FoldedPart>
        <p v-if="mayAsk && asksBelow" class="foot"><UiButton :loading="opening === 'begin'" @click="begin()">{{ say(how.words) }}</UiButton></p>
      </div>
    </ResourceState>

    <ActForm
      v-if="spec" open :title="spec.title" :body="spec.body" :about="spec.names ?? null" :note="spec.note ?? null" :action="spec.action" :size="spec.size ?? 'md'" :danger="spec.danger ?? false" :fields="spec.fields" :held="spec.held ?? {}"
      :said="spec.said" :send="send" @close="close" @done="budgets.load()"
    >
      <BudgetCard v-if="spec.about" :budget="spec.about" plain :office="spec.about.state === 'waiting' && spec.about.scope !== 'office' ? ofOffice : null" />
    </ActForm>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-4); }
.parts > * { min-width: 0; }
.foot { margin: 0; }
.rows { margin: 0; padding: 0; list-style: none; }
.rows--wait { display: flex; flex: 1 1 auto; flex-direction: column; }
</style>
