<script setup>
/*
 * What is meant about prices. What did we say of our prices, where does it hold, and does one of it wait for somebody? The rules in force lead,
 * store by store: the least prices as dots and how far a price may differ along one line. Beside them the rule that waits for a second person,
 * or the one that ends next. Under both every rule is a sentence with its number first.
 *
 * The counts are this page's own, because the server answers with every rule of the company at once, newest first, up to two hundred. Where it
 * reaches that bound the list says so.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RuleList from '../../../components/enterprise/commerce/RuleList.vue';
import RuleWaits from '../../../components/enterprise/commerce/RuleWaits.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StoresOfRules from '../../../components/enterprise/commerce/StoresOfRules.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { byStore, endsNext, standingOf } from '../../../lib/enterprise/priceRules.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { rowsApart, toldApart } from '../../../lib/enterprise/ofOneName.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { today } from '../../../lib/legalRisk.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.commerce.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/price-rules'));
const meta = computed(() => answer.data.value?.meta ?? {});
/* Two stores of one name are two lanes, and each says which of them it is. */
const all = computed(() => rowsApart(answer.data.value?.data ?? [], 'store', meta.value.stores, t, locale.value));
/* The most the server answers with. Beyond it the list says what it is showing. */
const MOST = 200;

const lanes = computed(() => byStore(all.value));
const holding = computed(() => all.value.filter((one) => standingOf(one) === 'holds'));
const waiting = computed(() => all.value.filter((one) => standingOf(one) === 'proposed'));
const ending = computed(() => endsNext(all.value, today()));
const isBoth = computed(() => waiting.value.length > 0 && ending.value !== null);

/* The narrowings worth a press, of the whole answer: the standing by a lens, and the store by its lane in the drawing. */
const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const store = ref(null);
const lenses = computed(() => LENSES.map((key) => ({ key, label: word(`lenses.${key}`), held: null })));
const shown = computed(() => all.value.filter((one) => (on.value === 'all' || standingOf(one) === on.value) && (store.value === null || String(one.store?.id ?? '') === store.value)));
const notes = computed(() => [store.value === null ? null : word('ofStore', { name: lanes.value.find(({ key }) => key === store.value)?.name ?? word('everyStore') }), word('subtitle'), all.value.length >= MOST ? word('atMost', { n: MOST }) : null]);
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));

/* On a phone both acts would take a row of their own over the first figure. There they stand with the rules they add to. */
const isPhone = useNarrow('row');
const dialog = useDialog(answer.load);
const named = (list) => (list ?? []).map(({ value, title }) => ({ value, label: typeof title === 'string' ? title : say(title) }));
const search = async (words) => named((await api.get('/price-rules/articles', { search: words })).data);
const propose = (kind) => dialog.ask({
    title: word(`${kind}Title`), action: word('propose'), body: word(`${kind}Means`), said: word('asked'), held: { currency: meta.value.currency ?? 'KWD' },
    fields: [
        { key: 'article', type: 'pick', label: word('article'), hint: word('articleHint'), search, required: kind === 'floor' },
        { key: 'store', type: 'choice', label: word('store'), options: named(meta.value.stores).map((one) => ({ ...one, label: toldApart(meta.value.stores, t, locale.value)(one.value, one.label) })), placeholder: word('everyStore') },
        kind === 'floor' ? { key: 'amount', type: 'money', currency: 'currency', label: word('amount'), required: true } : { key: 'percent', type: 'percent', label: word('percent'), required: true },
        { key: 'reason', type: 'choice', label: word('reason'), options: named(meta.value.reasons), required: true },
        { key: 'until', type: 'date', label: word('until'), hint: word('untilHint') },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
    ],
    send: (typed) => api.post('/price-rules', { kind, ...typed }),
});
/* Each name is held together, so that a number at its end stays there, and the line runs the way of the page whatever script begins it. */
const end = (one) => dialog.ask({
    title: word('endTitle'), about: (locale.value === 'ar' ? '\u200f' : '') + inOneLine([one.article?.name ?? word('everyArticle'), one.store?.name ?? word('everyStore')].map((name) => `\u2068${name}\u2069`), locale.value), note: say(one.kind.title),
    action: word('end'), body: word('endMeans'), said: word('ended'), fields: [], send: () => api.post(`/price-rules/${one.id}/end`, {}),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.commerce.pages.priceRules')">
    <template v-if="meta.may_propose && all.length > 0 && !isPhone" #actions>
      <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
      <UiButton variant="secondary" @click="propose('floor')">{{ word('floor') }}</UiButton>
    </template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[300]" @retry="again" /></template>
      <!-- With no price said, the page's one purpose is to say the first. -->
      <NothingYet v-if="all.length === 0" :text="word('none')" :means="word('noneMeans')">
        <template v-if="meta.may_propose">
          <UiButton @click="propose('floor')">{{ word('floor') }}</UiButton>
          <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
        </template>
        <OpenableLink :to="{ path: '/enterprise/commerce', query: { view: 'commerce.audit', ...entity } }">{{ word('openAudit') }}</OpenableLink>
      </NothingYet>
      <template v-else>
        <Gripping v-if="lanes.length > 0" form="step" :stacked="isBoth" :wide="8" :rows="isBoth ? [170, 110] : [240]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('inForce')" :wide="12" :grips="grips">
              <div class="force"><p><FigureText :value="holding.length" kind="count" /></p><StoresOfRules v-model="store" :lanes="lanes" /></div>
            </Tile>
          </template>
          <template #beside="{ grips }"><RuleWaits :waiting="waiting" :ending="waiting.length > 0 ? null : ending" :grips="grips" /></template>
          <RuleWaits v-if="isBoth" :waiting="[]" :ending="ending" />
        </Gripping>
        <!-- Where no rule is in force and none waits nothing leads over the list: its own head does, with what narrows it. -->
        <Register :class="{ under: lanes.length > 0 }" :opening="lanes.length > 0 ? 'line' : 'band'" :label="word('rules')" :noun="word('rules')" :held="shown.length" :notes="notes" :lenses="lenses" :on="on" @lens="on = $event">
          <template v-if="meta.may_propose && isPhone" #acts>
            <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
            <UiButton variant="secondary" @click="propose('floor')">{{ word('floor') }}</UiButton>
          </template>
          <!-- A lens that holds nothing says so where the rows would be: the lenses stay in reach over it. -->
          <StateBlock v-if="shown.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
          <RuleList v-else :rules="shown" :may-end="meta.may_propose" @end="end" />
          <template #foot><OpenableLink :to="{ path: '/enterprise/commerce', query: { view: 'commerce.audit', ...entity } }">{{ word('openAudit') }}</OpenableLink></template>
        </Register>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.force { display: grid; grid-template-columns: auto minmax(0, 1fr); flex: 1 1 auto; gap: var(--space-3) var(--space-7); }
.force p { margin: var(--space-2) 0 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
@media (max-width: 640px) { .force { grid-template-columns: minmax(0, 1fr); } .force p { font-size: var(--type-6); } }
.under { margin-block-start: var(--space-4); }
</style>
