<script setup>
/*
 * Where the money of one sale, one payment or one movement went. The way itself leads, stage after stage on a thread, and ends in an open ring
 * where the bank has not seen it. What waits for an answer on it is asked beside it on lime, what does not agree stands under that in the
 * hue of money at risk, and then the sale by its words and why each record belongs to the next.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AskedTie from '../../../components/enterprise/ties/AskedTie.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SaleWords from '../../../components/enterprise/ties/SaleWords.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import TieList from '../../../components/enterprise/ties/TieList.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import WayStations from '../../../components/enterprise/ties/WayStations.vue';
import { entityOf } from '../../../lib/enterprise/money.js';
import { amidLine, asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';

const route = useRoute();
const { kind, origin, key } = route.params;
const { t, tn, locale } = useI18n();
const word = (name, values) => t(`enterprise.ties.${name}`, values);
const say = (one) => sentenceOf(one, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/money/way/${kind}/${encodeURIComponent(origin)}/${encodeURIComponent(key)}`));
const { dialog, confirm, undo } = useMoneyActs(answer.load);
const way = computed(() => answer.data.value?.data ?? null);
const title = computed(() => (way.value === null ? null : `${say(way.value.start.kind.title)} ${way.value.start.name}`));

const isOne = (side, other) => side.key === other.key && side.origin === other.origin && side.kind.key === other.kind.key;
/** The first tie that is only asked leads the reader; the others of its kind wait in the list, and so does one between two records nobody shows them. */
const inHand = computed(() => way.value?.ties.find((tie) => tie.state.key === 'proposed' && tie.amount !== undefined && !(tie.from.hidden && tie.to.hidden)) ?? null);
const mayAnswer = computed(() => way.value?.may.decide === true && inHand.value !== null && !inHand.value.from.hidden && !inHand.value.to.hidden);
const standing = computed(() => (way.value?.ties ?? []).filter((tie) => tie !== inHand.value));
/** Records that are only asked about hang on the way by a broken thread. */
const asked = computed(() => {
    const [held, seen] = [(way.value?.levels ?? []).flatMap(({ sides }) => sides), []];
    for (const { from, to } of (way.value?.ties ?? []).filter((tie) => tie.state.key === 'proposed'))
        for (const side of [from, to]) if (![...held, ...seen].some((one) => isOne(one, side))) seen.push(side);

    return seen;
});
/** What reaches the company is the end of the question; a record that is no sale leads with its own amount. */
const reaches = computed(() => way.value?.sale?.words.find((one) => one.key === 'paid_out' && one.amounts.length > 0) ?? null);
const ends = computed(() => (asked.value.length === 0 && reaches.value?.state.key === 'expected' ? say(reaches.value.state.title) : null));
const isAtRisk = computed(() => way.value?.cases.some(({ state }) => ['open', 'reopened'].includes(state.key)));
const caseName = ({ about }) => (about.key ? about.name : tn('enterprise.ties.ofADay', about.number, { day: formatDate(about.day, locale.value) }));
</script>

<template>
  <EnterprisePage :title="title ?? t('enterprise.ties.pages.way')" :subtitle="way?.start.place ?? null">
    <ResourceState :resource="answer" :rows="8" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[420]" @retry="again" /></template>
      <Gripping form="step" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="reaches ? say(reaches.title) : word('onTheWay')" :wide="12" :grips="grips">
            <div class="reaches">
              <p v-for="amount in reaches ? reaches.amounts : [way.start.amount].filter(Boolean)" :key="amount.currency"><ViewFigure :metric="amount" /></p>
              <span v-if="reaches">{{ say(reaches.state.title) }}</span>
            </div>
            <WayStations :levels="way.levels" :start="way.start" :asked="asked" :ends="ends" />
          </Tile>
        </template>
        <template v-if="inHand || way.cases.length > 0" #beside="{ grips }">
          <Tile v-if="inHand" v-bind="onSignal(mayAnswer)" :title="say(inHand.state.title)" :wide="12" :grips="grips">
            <AskedTie :tie="inHand" :may-answer="mayAnswer" @confirm="confirm" @undo="undo" />
          </Tile>
        </template>
        <Tile v-if="way.cases.length > 0" :hue="isAtRisk ? 'coral' : null" :title="word('doesNotAgree')" :wide="12">
          <ul class="cases">
            <li v-for="one in way.cases" :key="one.id">
              <strong><ViewFigure :metric="one.difference" signed /></strong>
              <OpenableLink :to="{ path: `/enterprise/cases/${one.id}`, query: entityOf(route) }"><bdi>{{ caseName(one) }}</bdi></OpenableLink>
              <span>{{ isolateFigures(inOneLine([say(one.kind.title), one.about.place && asWritten(one.about.place), amidLine(say(one.state.title)), tn('enterprise.ties.days', one.days)], locale)) }}</span>
              <span>{{ say(one.reason.title) }}</span>
              <dl class="cases__sides"><div v-for="side in ['expected', 'observed']" :key="side"><dt>{{ word(side) }}</dt><dd><ViewFigure v-if="one[side]" :metric="one[side]" /><template v-else>{{ word('none') }}</template></dd></div></dl>
              <span v-if="one.waits_for_a_second">{{ word('waitsForOther') }}</span>
            </li>
          </ul>
        </Tile>
      </Gripping>
      <TileGrid>
        <Tile v-if="way.sale" :title="word('oneSale')" :wide="standing.length > 0 || way.ties.length === 0 ? 7 : 12">
          <SaleWords :words="way.sale.words" />
          <p class="quiet">{{ word('oneSaleNote') }}</p>
          <p v-if="way.sale.same > 0" class="quiet">{{ tn('enterprise.ties.sameSale', way.sale.same) }}</p>
        </Tile>
        <Tile v-if="standing.length > 0 || way.ties.length === 0" :title="word('whyTied')" :wide="way.sale ? 5 : 12">
          <p v-if="way.ties.length === 0" class="quiet">{{ word('nothingTied') }}</p>
          <TieList v-else brief :ties="standing" :may-decide="way.may.decide" class="why" :class="{ 'why--wide': !way.sale }" @confirm="confirm" @undo="undo" />
        </Tile>
      </TileGrid>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.reaches { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); color: var(--text-2); }
.reaches p { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.cases { display: grid; gap: var(--space-5); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.cases li { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.cases strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.cases a { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.cases__sides { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; }
.cases__sides div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.cases__sides dd { margin: 0; font-weight: var(--weight-name); }
.quiet { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.why { margin-block-start: var(--space-3); }
.why--wide :deep(.ties) { grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); }
</style>
