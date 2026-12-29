<script setup>
/* Every way to the public web: what it does, whom it asks, what it costs and how it stands. */
import { computed, ref } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    ways: { type: Array, required: true },
    services: { type: Array, required: true },
    mayManage: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const ui = useUiStore();
const { busy, refusals, run } = useAct();

const number = (value) => formatNumber(value, { locale: locale.value });
const when = (value) => (value ? formatDateTime(value, locale.value) : null);
const priceOf = (way) => (way.is_paid
    ? (way.price ? t('strategy.fetch.ways.priceEach', { price: `${way.price} ${way.currency}` }) : t(way.key === 'model' ? 'strategy.fetch.ways.priceOfModel' : 'strategy.fetch.ways.priceMissing'))
    : t('strategy.fetch.ways.free'));

function limitOf(way) {
    if (way.is_paid) return way.searches_a_day ? t('strategy.fetch.ways.searchesOf', { asked: number(way.asked_today), most: number(way.searches_a_day) }) : t('strategy.fetch.ways.searchesNoLimit', { asked: number(way.asked_today) });
    if (way.key === 'plain') return t('strategy.fetch.ways.limitsPlain', { pages: number(way.limits.pages_a_day), between: number(way.limits.seconds_between), seconds: number(way.limits.seconds) });

    return way.key === 'browser' ? t('strategy.fetch.ways.limitsBrowser', { requests: number(way.limits.requests), seconds: number(way.limits.seconds) }) : null;
}

const facts = (way) => [
    { key: 'provider', label: t('strategy.fetch.ways.asks'), value: way.provider ?? t(`strategy.fetch.ways.${way.key}.asks`), sentence: true },
    { key: 'languages', label: t('strategy.fetch.ways.languages'), value: t(`strategy.fetch.ways.${way.key}.languages`), sentence: true },
    { key: 'fresh', label: t('strategy.fetch.ways.fresh'), value: t(`strategy.fetch.ways.${way.key}.fresh`), sentence: true },
    { key: 'reads', label: t('strategy.fetch.ways.reads'), value: t(`strategy.fetch.ways.${way.key}.reads`), sentence: true },
    { key: 'price', label: t('strategy.fetch.ways.price'), value: priceOf(way), sentence: true },
    { key: 'limit', label: t('strategy.fetch.ways.limit'), value: limitOf(way), sentence: true },
    { key: 'key', label: t('strategy.fetch.ways.key'), value: way.key === 'service' ? t(way.has_key ? 'strategy.fetch.ways.keyKept' : 'strategy.fetch.ways.keyMissing') : null, sentence: true },
    { key: 'payer', label: t('strategy.fetch.ways.payer'), value: way.answers_for_it },
    { key: 'success', label: t('strategy.fetch.lastSuccess'), value: when(way.last_success_at) ?? t('strategy.fetch.neverYet'), sentence: true },
    { key: 'error', label: t('strategy.fetch.lastError'), value: when(way.last_error_at), note: said(way.last_error, locale.value), sentence: true },
    { key: 'older', label: t('strategy.fetch.ways.readOlder'), value: way.read_by_an_older_version ? number(way.read_by_an_older_version) : null },
];

/** The free ones first, as they are asked. */
const inOrder = computed(() => [...props.ways].sort((one, other) => one.is_paid - other.is_paid));
/** The way whose form is open. */
const open = ref(null);
const limit = computed(() => ({ key: 'searches_a_day', type: 'number', label: t('strategy.fetch.ways.searchesADay'), hint: t('strategy.fetch.ways.searchesADayHint') }));
const fields = computed(() => (open.value?.key === 'service' ? [
    { key: 'service', type: 'choice', label: t('strategy.fetch.ways.serviceField'), required: true, options: props.services.map((one) => ({ value: one.key, label: one.name })) },
    { key: 'secret', type: 'password', autocomplete: 'new-password', label: t('strategy.fetch.ways.secret'), hint: t(open.value.has_key ? 'strategy.fetch.ways.secretHintKept' : 'strategy.fetch.ways.secretHint'), required: !open.value.has_key },
    { key: 'price', type: 'number', label: t('strategy.fetch.ways.priceField'), hint: t('strategy.fetch.ways.priceHint'), required: true },
    limit.value,
] : [limit.value]));
const termsOf = (way) => props.services.find((one) => one.key === way.service)?.terms ?? null;

const change = (way, body) => center.put(`/sources/adapters/${way.key}`, body);
/** One button is under way, and not all of them. */
const at = ref(null);

async function act(name, request, words) {
    at.value = name;
    if (await run(request)) { ui.toast(t(words)); emit('changed'); }
}

const turn = (way) => act(way.key, () => change(way, { is_on: !way.is_on }), way.is_on ? 'strategy.fetch.ways.turnedOff' : 'strategy.fetch.ways.turnedOn');
const look = () => act('look', () => center.post('/sources/browser/look'), 'strategy.fetch.ways.lookedAt');
const forgetKey = (way) => act('forget', () => change(way, { secret: null, is_on: false }), 'strategy.fetch.ways.keyForgotten');
</script>

<template>
  <PageSection :title="t('strategy.fetch.ways.each')">
    <ul class="ways">
      <li v-for="way in inOrder" :id="`way-${way.key}`" :key="way.key" class="way" :class="`is-${way.is_held ? 'held' : way.state}`">
        <div class="way__head">
          <h3>{{ t(`strategy.fetch.ways.${way.key}.name`) }}</h3>
          <span class="way__state"><i aria-hidden="true" />{{ t(way.is_held ? 'strategy.fetch.ways.states.held' : `strategy.fetch.ways.states.${way.state}`) }}</span>
        </div>
        <p class="way__does">{{ t(`strategy.fetch.ways.${way.key}.does`) }}</p>
        <p v-if="way.reason && way.state === 'not_ready'" class="way__why">{{ said(way.reason, locale) }}</p>
        <RefusalNote v-if="at === way.key" :reasons="refusals" />
        <div v-if="mayManage && way.key !== 'plain'" class="way__acts">
          <UiButton v-if="way.key === 'service'" size="sm" @click="open = way">{{ t(way.has_key ? 'strategy.fetch.ways.change' : 'strategy.fetch.ways.setUp') }}</UiButton>
          <UiButton v-else-if="way.key === 'model'" size="sm" @click="open = way">{{ t('strategy.fetch.ways.limitAct') }}</UiButton>
          <UiButton v-if="way.key === 'browser' && way.is_on" size="sm" :loading="busy && at === 'look'" @click="look">{{ t('strategy.fetch.ways.look') }}</UiButton>
          <UiButton v-if="way.key !== 'service' || way.has_key || way.is_on" size="sm" :variant="way.is_on ? 'ghost' : 'secondary'" :loading="busy && at === way.key" @click="turn(way)">{{ t(way.is_on ? 'strategy.fetch.ways.turnOff' : 'strategy.fetch.ways.turnOn') }}</UiButton>
          <UiButton v-if="way.has_key" size="sm" variant="danger-quiet" :loading="busy && at === 'forget'" @click="forgetKey(way)">{{ t('strategy.fetch.ways.forgetKey') }}</UiButton>
        </div>
        <FoldedPart :label="t('strategy.fetch.ways.more')">
          <FactList :facts="facts(way)" />
          <a v-if="termsOf(way)" class="way__terms" :href="termsOf(way)" target="_blank" rel="noopener noreferrer">{{ t('strategy.fetch.ways.terms') }}</a>
        </FoldedPart>
      </li>
    </ul>

    <ActForm
      v-if="open" open :title="t(`strategy.fetch.ways.${open.key}.name`)" :body="t(`strategy.fetch.ways.${open.key}.form`)" :action="t('app.save')" :fields="fields"
      :held="{ service: open.service, price: open.price, searches_a_day: open.searches_a_day }" :send="(body) => change(open, body)" :said="t('strategy.fetch.saved')"
      @close="open = null" @done="open = null; emit('changed')"
    />
  </PageSection>
</template>

<style scoped>
.ways { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.way { display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); scroll-margin-block-start: var(--space-5); }
.way__head { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2) var(--space-3); }
.way__head h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.way__state { flex: none; display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.way__state i { inline-size: 12px; block-size: 12px; border-radius: 50%; background: var(--sky-hue); }
.is-off .way__state i { background: none; box-shadow: inset 0 0 0 2px var(--rest-lit); }
.is-held .way__state i { background: var(--amber-hue); }
.is-not_ready .way__state i { background: none; box-shadow: inset 0 0 0 2.5px var(--coral-hue); }
.way__does, .way__why { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.way__why { color: var(--text); }
.way__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.way > :last-child { margin-block-start: auto; }
.way__terms { display: inline-block; padding-block: var(--space-2); font-size: var(--type-1); }
</style>
