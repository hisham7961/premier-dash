<script setup>
/*
 * How much of the money hangs together, and where a number in hand went.
 *
 * It leads with the way itself, from the orders of a shop over the payments and the payouts to the bank, each stage as long as it is tied and
 * hatched where it is not yet, a line for each currency. What leaves the way or goes beside it stands under it. The figure counts records, for
 * amounts of different currencies are never added. The one act, following a number, is on lime beside the way with what it found, and it leads for a reader
 * who may not see how much is tied.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FollowNumber from '../../../components/enterprise/ties/FollowNumber.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MoneyChain from '../../../components/enterprise/ties/MoneyChain.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TiedCell from '../../../components/enterprise/ties/TiedCell.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { chainOf } from '../../../lib/enterprise/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const number = computed(() => String(route.query.number ?? '').trim());
const agreed = useEnterpriseResource((ask) => ask('/money/agreed'));

const told = computed(() => agreed.data.value?.data ?? []);
const chain = computed(() => chainOf(told.value, (title) => sentenceOf(title, locale.value)));
/** What nothing could be tied to, and why: it stands by itself, for no waiting will change it. */
const cannot = computed(() => [...chain.value.stages, ...chain.value.beside].flatMap(({ key, name, rows }) => rows.filter((one) => one.cannot > 0).map((one) => ({ ...one, key, name }))));
/** Two or three pieces beside the way have room under the search, where nothing there cannot be tied. */
const isShort = computed(() => cannot.value.length === 0 && chain.value.beside.reduce((sum, { rows }) => sum + rows.length, 0) <= 3);
const all = computed(() => told.value.reduce((sum, one) => sum + one.count, 0));
const tied = computed(() => told.value.reduce((sum, one) => sum + one.tied, 0));
const days = computed(() => {
    const meta = agreed.data.value?.meta;

    return meta ? word('daysOf', { from: formatDate(meta.from, locale.value), to: formatDate(meta.to, locale.value) }) : null;
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.money')" :subtitle="word('moneySubtitle')">
    <ResourceState :resource="agreed" :rows="5" page>
      <template #coming="{ state, closed, again }">
        <Gripping v-if="state !== 'loading'" form="step" :wide="8" :rows="[200, 0]">
          <template #lead="{ grips }"><FollowNumber rank="lead" :grips="grips" /></template>
          <template #beside="{ grips }"><Tile :title="word('tied')" :wide="12" :grips="grips"><StateBlock :state="state" stays v-bind="closed" @retry="again" /></Tile></template>
        </Gripping>
        <PageComing v-else :state="state" form="step" :wide="9" :rows="[560]" @retry="again" />
      </template>
      <!-- What is told of these days says nothing of a number of before: it is looked for all the same. -->
      <Gripping form="step" beside-first :stacked="isShort" :wide="9">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('tied')" :period="days" :wide="12" :grips="grips">
            <template v-if="told.length > 0">
              <p class="count"><FigureText :value="tied" kind="count" /><span>{{ isolateFigures(word('tiedSay', { all: formatNumber(all, { locale }) })) }}</span></p>
              <MoneyChain v-if="chain.stages.length > 0" :stages="chain.stages" />
              <p class="key">{{ word('chainKey') }}</p>
            </template>
            <StateBlock v-else state="empty" shape="links" stays :title="word('nothingAsked')" :body="word('nothingAskedMeans')" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <FollowNumber :grips="grips" />
        </template>
        <Tile v-if="cannot.length > 0" hue="amber" :title="word('cannotBe')" :wide="12">
          <ul class="cannot">
            <li v-for="one in cannot" :key="`${one.key}${one.currency}`">
              <strong v-if="one.cannot_amount"><ViewFigure :metric="one.cannot_amount" /></strong>
              <span>{{ isolateFigures(inOneLine([one.name, tn('enterprise.ties.cannotOf', one.cannot)], locale)) }}</span>
              <span v-if="one.why">{{ sentenceOf(one.why, locale) }}</span>
            </li>
          </ul>
        </Tile>
        <Tile v-else-if="chain.beside.length > 0 && isShort" :title="word('besideTitle')" :wide="12">
          <ul class="beside">
            <template v-for="kind in chain.beside" :key="kind.key">
              <li v-for="one in kind.rows" :key="one.currency"><h3>{{ kind.name }}</h3><TiedCell :one="one" :hue="kind.hue" /></li>
            </template>
          </ul>
        </Tile>
      </Gripping>
      <Tile v-if="chain.beside.length > 0 && !isShort" :title="word('besideTitle')" :wide="12">
        <ul class="beside">
          <template v-for="kind in chain.beside" :key="kind.key">
            <li v-for="one in kind.rows" :key="one.currency"><h3>{{ kind.name }}</h3><TiedCell :one="one" :hue="kind.hue" /></li>
          </template>
        </ul>
      </Tile>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.key { margin: var(--space-5) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cannot { display: grid; gap: var(--space-4); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.cannot li { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.cannot strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.beside { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); gap: var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.beside h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
