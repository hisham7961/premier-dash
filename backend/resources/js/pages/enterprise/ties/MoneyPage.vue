<script setup>
/*
 * How much of the money hangs together, and where a number in hand went.
 *
 * It leads with the way itself, from the orders of a shop over the payments and the payouts to the bank, each stage as long as it is tied and
 * hatched where it is not yet, a line for each currency. What leaves the way or goes beside it stands under it. The figure counts records, for
 * amounts of different currencies are never added. The one act, following a number, is on lime beside the way with what it found.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MoneyChain from '../../../components/enterprise/ties/MoneyChain.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TiedCell from '../../../components/enterprise/ties/TiedCell.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { chainOf } from '../../../lib/enterprise/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const [route, router] = [useRoute(), useRouter()];
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const typed = ref(String(route.query.number ?? ''));
const number = computed(() => String(route.query.number ?? '').trim());
const found = useEnterpriseResource((ask) => (number.value === '' ? Promise.resolve({ data: [] }) : ask('/money/find', { number: number.value })), { also: () => [number.value] });
const sides = computed(() => found.data.value?.data ?? []);
const agreed = useEnterpriseResource((ask) => ask('/money/agreed'));
const search = () => router.replace({ path: route.path, query: { ...route.query, number: typed.value.trim() || undefined } });

const told = computed(() => agreed.data.value?.data ?? []);
const chain = computed(() => chainOf(told.value, (title) => sentenceOf(title, locale.value)));
/** What nothing could be tied to, and why: it stands by itself, for no waiting will change it. */
const cannot = computed(() => [...chain.value.stages, ...chain.value.beside].flatMap(({ key, name, rows }) => rows.filter((one) => one.cannot > 0).map((one) => ({ ...one, key, name }))));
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
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="9" :rows="[560]" @retry="again" /></template>
      <StateBlock v-if="told.length === 0 && number === ''" state="empty" shape="links" :title="word('nothingAsked')" :body="word('nothingAskedMeans')" />
      <Gripping v-else form="step" beside-first :wide="9">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('tied')" :period="days" :wide="12" :grips="grips">
            <template v-if="told.length > 0">
              <p class="count"><FigureText :value="tied" kind="count" /><span>{{ isolateFigures(word('tiedSay', { all: formatNumber(all, { locale }) })) }}</span></p>
              <MoneyChain v-if="chain.stages.length > 0" :stages="chain.stages" />
              <p class="key">{{ word('chainKey') }}</p>
            </template>
            <p v-else class="key">{{ word('nothingAsked') }}</p>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile rank="signal" :title="word('findTitle')" :wide="12" :grips="grips">
            <form class="find" role="search" @submit.prevent="search">
              <UiField :label="word('number')" for-id="money-number" :hint="word('numberHint')"><UiInput id="money-number" v-model="typed" dir="auto" maxlength="120" /></UiField>
              <UiButton type="submit" variant="primary">{{ word('find') }}</UiButton>
            </form>
            <ResourceState v-if="number !== ''" :resource="found" :rows="2">
              <p v-if="sides.length === 0" class="find__none" role="status">{{ word('notFound') }}</p>
              <ul v-else class="found" :aria-label="word('found')"><li v-for="side in sides" :key="`${side.kind.key}${side.origin}${side.key}`"><SideLine :side="side" /></li></ul>
            </ResourceState>
          </Tile>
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
      </Gripping>
      <Tile v-if="chain.beside.length > 0" :title="word('besideTitle')" :wide="12">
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
.find { display: grid; justify-items: start; gap: var(--space-4); margin-block-start: var(--space-3); }
.find > :first-child { inline-size: 100%; }
@media (max-width: 640px) { .find { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); } .find > :last-child { align-self: start; margin-block-start: calc(var(--type-1) * var(--leading-body) + var(--space-2)); } }
.find__none { margin: var(--space-5) 0 0; line-height: var(--leading-body); }
.found { list-style: none; margin: var(--space-5) 0 0; padding: 0; }
.found li { padding-block: var(--space-3); }
.cannot { display: grid; gap: var(--space-4); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.cannot li { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.cannot strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.beside { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); gap: var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.beside h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
