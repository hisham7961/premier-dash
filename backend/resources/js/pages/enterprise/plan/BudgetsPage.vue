<script setup>
/*
 * The budgets of a company. Which year does each of them cover, what does it say, and which does nobody stand behind yet? Every one is a lane
 * over the same months with today across all of them, full where it holds and hatched where it waits or is still written. Beside it on lime what
 * waits for a second person, or a draft nobody was asked about; under that those one person set without a version. Then each budget as it was
 * written, by whom and why.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import BudgetYears from '../../../components/enterprise/plan/BudgetYears.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MoneyText from '../../../components/MoneyText.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { amidLine, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { periodsFrom, usePlanningWords } from '../../../lib/enterprise/planning.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useBudgetForms } from './useBudgetForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const router = useRouter();
const { t, locale, word, say, entity, toneOf, signed, titled, amount, span, inWords } = usePlanningWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/budgets'));
const meta = computed(() => answer.data.value?.meta ?? {});
const all = computed(() => answer.data.value?.data ?? []);
const byHand = computed(() => meta.value.by_hand ?? []);
const pageOf = (one) => ({ path: `/enterprise/budgets/${one.id}`, query: entity.value });
const line = (parts) => inOneLine(parts.filter(Boolean), locale.value);
const years = (one) => span([one.starts_on, one.ends_on].map((day) => day.slice(0, 7)));
const cellsOf = (one) => periodsFrom(one.starts_on, one.period_type.value);

/* The lanes: what holds first, then what nobody approved yet. One that no longer holds has none. */
const ORDER = ['approved', 'asked', 'draft'];
const EARNED = ['revenue', 'gross_profit'];
const isEarned = (one) => (one.direction ? one.direction === 'earn' : EARNED.includes(one.measure));
const laneOf = (one, more) => { const cells = cellsOf(one); return { key: one.id ?? one.key, one, name: titled(one), isEarned: isEarned(one), from: cells[0][0], until: cells.at(-1)[1], cells: cells.length, ...more }; };
const lanes = computed(() => [
    ...ORDER.flatMap((state) => all.value.filter((one) => one.state.value === state)).map((one) => laneOf(one, { to: pageOf(one), holds: one.state.value === 'approved', says: line([say(one.period_type.title), one.state.value === 'approved' ? null : say(one.state.title)]) })),
    ...byHand.value.map((one) => laneOf(one, { to: null, holds: true, says: line([say(one.period_type.title), word('byHand')]) })),
]);

/* What waits for somebody. */
const way = useApprovalsWay();
const asked = computed(() => all.value.filter(({ state }) => state.value === 'asked'));
const drafts = computed(() => all.value.filter(({ state }) => state.value === 'draft'));
const waits = computed(() => asked.value[0] ?? (meta.value.may_plan ? drafts.value[0] : null) ?? null);
const isAsked = computed(() => asked.value.length > 0);
const more = computed(() => (isAsked.value ? asked.value : drafts.value).length - 1);
const hasBeside = computed(() => Boolean(waits.value) || byHand.value.length > 0);

/* Each as it was written. */
const LENSES = ['all', 'asked', 'draft', 'approved', 'replaced'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: word(`lenses.${key}`), held: null })));
const shown = computed(() => all.value.filter(({ state }) => on.value === 'all' || state.value === on.value));
const usual = computed(() => theUsual(shown.value.map(({ state }) => state.value)));
const notes = computed(() => {
    const found = shown.value.find(({ state }) => state.value === usual.value);

    return [found ? t('enterprise.ground.usualRow', { label: word('state'), value: say(found.state.title) }) : null];
});
const lines = computed(() => shown.value.map((one) => ({
    key: one.id, one, name: titled(one), to: pageOf(one), state: one.state.value === usual.value ? null : say(one.state.title), tone: toneOf(one), quote: one.why,
    about: [line([years(one), amidLine(word('version', { n: one.number }))]), signed(one).filter(Boolean).join('. '), one.holds && one.holds.id !== one.id ? word('holdsNow', { n: one.holds.number, amount: amount(one.holds.total, one) }) : null],
})));

const dialog = useDialog(answer.load);
const { write, revise } = useBudgetForms(dialog, api, ({ data }) => router.push({ path: `/enterprise/budgets/${data.id}`, query: entity.value }));
</script>

<template>
  <EnterprisePage :title="word('pages.budgets')" :purpose="word('subtitle')">
    <template v-if="meta.may_plan && lanes.length + all.length > 0" #actions><UiButton :disabled="dialog.opening.value !== null" @click="write">{{ word('write') }}</UiButton></template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[430]" @retry="again" /></template>
      <NothingYet v-if="lanes.length + all.length === 0" :text="meta.not_yours ? word('notYours', { n: meta.not_yours }) : word('none')" :means="meta.not_yours ? null : word('noneMeans')"><UiButton v-if="meta.may_plan" variant="primary" :disabled="dialog.opening.value !== null" @click="write">{{ word('write') }}</UiButton></NothingYet>
      <template v-else>
        <Gripping v-if="lanes.length > 0" form="step" stacked :wide="hasBeside ? 8 : 12" :rows="[250, 180]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('covers')" :wide="12" :grips="grips">
              <BudgetYears :budgets="lanes"><template #amount="{ budget: { one } }"><MoneyText :value="one.total" :currency="one.currency" :decimals="one.decimals" tone="neutral" /></template></BudgetYears>
            </Tile>
          </template>
          <template v-if="waits" #beside="{ grips }">
            <Tile v-bind="onSignal(isAsked ? way !== null : true)" class="waits" :title="say(waits.state.title)" :wide="12" :grips="grips">
              <p class="waits__name"><OpenableLink :to="pageOf(waits)"><bdi>{{ titled(waits) }}</bdi></OpenableLink></p>
              <p class="waits__why" dir="auto">{{ waits.why }}</p>
              <p>{{ signed(waits).filter(Boolean).join('. ') }}</p>
              <div class="acts"><ApprovalsLink v-if="isAsked" act /><UiButton v-else variant="primary" :to="pageOf(waits)">{{ word('openDraft') }}</UiButton><UiButton v-if="more > 0" variant="ghost" @click="on = waits.state.value">{{ word('andMore', { n: formatNumber(more, { locale }) }) }}</UiButton></div>
            </Tile>
          </template>
          <template v-if="byHand.length > 0" #[waits?`default`:`beside`]="told">
            <Tile class="waits" :title="word('byHand')" :wide="12" :grips="waits ? {} : told.grips">
              <ul>
                <li v-for="one in byHand" :key="one.key">
                  <p class="waits__one"><bdi>{{ titled(one) }}</bdi></p>
                  <p>{{ word('byHandSince', { from: span([one.starts_on, one.starts_on].map((day) => day.slice(0, 7))) }) }}</p>
                  <UiButton v-if="meta.may_plan" size="sm" variant="secondary" :aria-label="calledBy(word('revise'), `${word('revise')}: ${inWords(one.figure)}`)" @click="revise(one.about)">{{ word('revise') }}</UiButton>
                </li>
              </ul>
              <p>{{ word('byHandMeans') }}</p>
            </Tile>
          </template>
        </Gripping>
        <Register v-if="all.length > 0" class="under" opening="line" :label="word('asWritten')" :noun="word('asWritten')" :held="shown.length" :notes="notes" :lenses="lenses" :on="on" @lens="on = $event">
          <StateBlock v-if="lines.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
          <!-- What a version came to that holds no longer: it has no lane above. -->
            <RowList v-else :rows="lines"><template #aside="{ row }"><MoneyText v-if="!ORDER.includes(row.one.state.value)" :value="row.one.total" :currency="row.one.currency" :decimals="row.one.decimals" tone="neutral" /></template></RowList>
        </Register>
      </template>
      <p v-if="meta.not_yours && lanes.length + all.length > 0" class="quiet under">{{ word('notYours', { n: meta.not_yours }) }}</p>
      <p class="under"><OpenableLink :to="{ path: '/enterprise/treasury', query: { view: 'treasury.plan', ...entity } }">{{ word('openPlan') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.quiet { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__name { margin-block: var(--space-3) var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__why { margin-block: var(--space-3) var(--space-2); font-size: var(--type-2); }
.waits .waits__one { font-size: var(--type-2); font-weight: var(--weight-name); }
.waits ul { display: grid; gap: var(--space-4); margin: var(--space-3) 0; padding: 0; list-style: none; }
.waits li { display: grid; justify-items: start; gap: var(--space-2); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-5); }
</style>
