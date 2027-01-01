<script setup>
/*
 * How much may pass without anybody deciding. Each kind of difference is a gate, closed but for the smallest coin or open as far as somebody
 * approved, and the one that is pressed says who approved it and takes another amount. What one person decides alone is a rule of another kind and
 * has a piece of its own; what waits for a second person is answered on lime beside the gates, and on a phone before them where this reader answers it.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AloneOrTwo from '../../../components/enterprise/ties/AloneOrTwo.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gates from '../../../components/marks/Gates.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RequestCard from '../../../components/enterprise/ties/RequestCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { named } from '../../../lib/enterprise/named.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });
const answer = useEnterpriseResource((ask) => ask('/cases/tolerances'));
const rules = computed(() => (answer.data.value?.data.rules ?? []).map((one) => ({
    ...one, title: sentenceOf(one.title, locale.value), since: one.now ? inOneLine([one.now.approved_by && named(one.now.approved_by), one.now.since && formatDate(one.now.since, locale.value)], locale.value) : null,
})));
const alone = computed(() => rules.value.find(({ key }) => key === 'by_hand') ?? null);
const kinds = computed(() => rules.value.filter(({ key }) => key !== 'by_hand'));
const set = computed(() => kinds.value.filter(({ now }) => now !== null));
/** Of each currency the largest amount anybody allowed or asked for: the measure its gates share. */
const most = computed(() => kinds.value.flatMap(({ now, proposed }) => [now, proposed]).filter((one) => one?.amount).reduce((all, { amount }) => all.set(amount.currency, Math.max(all.get(amount.currency) ?? 0, Number(amount.value))), new Map()));
const share = (one) => (one?.amount && most.value.get(one.amount.currency) > 0 ? Number(one.amount.value) / most.value.get(one.amount.currency) : null);
const gates = computed(() => kinds.value.map((one) => ({ key: one.key, name: one.title, rule: one, open: share(one.now), asked: share(one.proposed), says: set.value.length > 0 && !one.now ? word('smallestCoin') : '' })));
const picked = ref(null);
const chosen = computed({ get: () => (kinds.value.some(({ key }) => key === picked.value) ? picked.value : (set.value[0] ?? kinds.value[0])?.key ?? null), set: (key) => { picked.value = key; } });
const rule = computed(() => kinds.value.find(({ key }) => key === chosen.value) ?? null);

/** What this reader can answer comes before what waits for somebody else. */
const requests = computed(() => [...(answer.data.value?.data.requests ?? [])].sort((a, b) => Number(b.may_answer) - Number(a.may_answer)));
const { dialog, propose, approve, refuse } = useMoneyActs(answer.load);
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.tolerances')" :subtitle="word('tolerancesSubtitle')">
    <ResourceState :resource="answer" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="lead" :rows="[480]" @retry="again" /></template>
      <Gripping v-if="rule" form="step" stacked :beside-first="requests.some((one) => one.may_answer)" :wide="8" :rows="[300]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('mayPass')" :wide="12" :grips="grips">
            <div class="answer">
              <p v-if="set.length === 0" class="answer__says">{{ word('smallestCoin') }}</p>
              <p v-else class="answer__sum"><FigureText :value="set.length" kind="count" /> <span>{{ isolateFigures(word('ofKinds', { n: n(kinds.length) })) }}</span></p>
              <p>{{ isolateFigures(word(set.length === 0 ? 'noneSet' : 'inItsCurrency', { n: n(kinds.length) })) }}</p>
            </div>
            <Gates v-model="chosen" :gates="gates" :label="word('kind')"><template #says="{ gate }"><ViewFigure v-if="gate.rule.now?.amount" :metric="gate.rule.now.amount" /><template v-else>{{ gate.says }}</template></template></Gates>
            <div class="read">
              <div>
                <h3>{{ rule.title }}</h3>
                <p v-if="rule.now"><ViewFigure :metric="rule.now.amount" /><template v-if="rule.now.percent">{{ ' ' }}{{ isolateFigures(word('orPercent', { percent: rule.now.percent })) }}</template>. {{ word('approvedBy') }}: {{ isolateFigures(rule.since) }}</p>
                <p v-else>{{ word('notSetYet') }}</p>
                <p v-if="rule.now?.why"><span><bdi><q>{{ rule.now.why }}</q></bdi></span></p>
                <p v-if="rule.proposed" class="read__waits">{{ word('waitsForOther') }}: <ViewFigure :metric="rule.proposed.amount" /></p>
              </div>
              <UiButton v-if="!rule.proposed" variant="secondary" :aria-label="calledBy(word('propose.act'), rule.title)" @click="propose(rule)">{{ word('propose.act') }}</UiButton>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="requests.length > 0" v-bind="onSignal(requests[0].may_answer)" :title="word('waiting')" :wide="12" :grips="grips">
            <div class="requests">
              <RequestCard v-for="one in requests" :key="one.id" :request="one" @approve="approve" @refuse="refuse">
                <p v-if="one.amount" class="requests__sum"><ViewFigure :metric="one.amount" :signed="Boolean(one.case)" /></p>
                <OpenableLink v-if="one.case" :to="{ path: `/enterprise/cases/${one.case}`, query: entityOf(route) }">{{ word('openCase') }}</OpenableLink>
              </RequestCard>
            </div>
          </Tile>
          <AloneOrTwo v-else-if="alone" :rule="alone" :grips="grips" @propose="propose" />
        </template>
        <AloneOrTwo v-if="requests.length > 0 && alone" :rule="alone" @propose="propose" />
      </Gripping>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.answer p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.answer .answer__says { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.answer .answer__sum { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.answer__sum span { font-size: var(--type-2); font-weight: var(--weight-text); }
.answer__sum > :first-child { font-size: inherit; font-weight: inherit; }
.read { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-5); margin-block-start: var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.read h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.read p { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.read .read__waits { font-weight: var(--weight-name); color: var(--text); }
.requests { display: grid; gap: var(--space-6); margin-block-start: var(--space-3); }
.requests a { justify-self: start; display: inline-flex; align-items: center; min-block-size: 40px; color: inherit; font-weight: var(--weight-name); text-decoration-line: underline; text-underline-offset: 4px; }
.requests p.requests__sum { margin: 0; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
</style>
