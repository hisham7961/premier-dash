<script setup>
/*
 * The first screen of a record: what it is, where it stands, and what to do about it.
 *
 *     <RecordHead :kind="t('orders.number')" :name="order.number" :under="order.customer.name" hue="violet"
 *                 :figure-label="t('orders.amount')" :told="[{ key, label, value }]" back-to="/orders" :back-label="t('orders.title')" :alone="'/orders/7'">
 *         <template #figure><FigureText … /></template>
 *         <template #beside>…</template>      sentences beside the figure, where `told` has only values
 *         <template #standing><Way … /></template>
 *         <template #course><LifeSpan … /></template>      the one drawing of the record, under its figure: its days, its way
 *         <template #acts>…</template>
 *     </RecordHead>
 *
 * The record is a block of the colour of its matter: an order is violet, what is owed coral, money in hand azure, a customer orchid,
 * goods amber, what comes from outside sky, a paper of the law graphite. On it stand the name, whose it is, the one figure that decides
 * and at most three things said of it. Where it stands grips into its corner on a page of its own, and stands under it beside a list.
 *
 * The corner that is taken out holds the way to the record's own page (`alone`), or to the register it was opened from (`backTo`): the
 * register is named only where it is not one of the pages in the row above. The neighbours of the record in its list are two round
 * buttons (`useTurns`).
 */
import { computed, onBeforeUnmount, onMounted, onUpdated, ref } from 'vue';
import { RouterLink } from 'vue-router';
import Piece from './Piece.vue';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import RoundWay from './RoundWay.vue';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { giveName } from '../../composables/useActedOn.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useGripping } from '../../composables/useGripping.js';
import { useTurns } from '../../composables/useTurns.js';

const props = defineProps({
    /** The word for this kind of record, quiet above its name. */
    kind: { type: String, default: null },
    name: { type: String, required: true },
    /** Whose it is, or where it belongs: one line. */
    under: { type: String, default: null },
    /** The colour of its matter: a hue of `design/tokens.json`. */
    hue: { type: String, default: 'graphite' },
    /** What the figure beside the name is. */
    figureLabel: { type: String, default: null },
    /** Two or three things said of it in the head: `[{ key, label, value }]`, or a figure `{ metric, kind, change }`; `late` is a word of warning at its side. What the server did not send is left out. */
    told: { type: Array, default: () => [] },
    backTo: { type: [String, Object], default: null },
    backLabel: { type: String, default: null },
    /** Its own page, for a record that is read beside its list. */
    alone: { type: String, default: null },
    level: { type: Number, default: 1 },
    /** How tall what stands in its corner is at the least, on a wide page. What says more is as tall as its words. */
    stands: { type: Number, default: 134 },
    /** The colour of that corner where it says something of its own: lime for what wants somebody. */
    standsIn: { type: String, default: null },
    /** It stands at the top, beside the name: what is drawn under them then has the whole width. */
    standsHigh: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
giveName(() => props.name);
const openable = useOpenable();
const turns = useTurns();
const back = computed(() => (props.backTo ? openable(props.backTo) : null));
const opens = computed(() => (props.alone ? openable(props.alone) : null));
const facts = computed(() => props.told.filter((fact) => fact && (fact.metric || !['', null, undefined].includes(fact.value))));
const ways = computed(() => [
    { key: 'before', to: turns.value?.before, icon: 'up', label: t('records.before') },
    { key: 'after', to: turns.value?.after, icon: 'down', label: t('records.after') },
]);
const n = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
const host = ref(null);
const isWide = useGripping(host);
const BUTTON = [62, 62];
const GAP = 10;
const standing = ref(null);
const tall = ref(0);
const measure = () => { tall.value = standing.value?.$el?.offsetHeight ?? 0; };
let watching = null, seen = null;
/** What stands in the corner may come, go and grow while the record is open. */
const follow = () => {
    const now = standing.value?.$el ?? null;
    if (now === seen) return;
    watching?.disconnect(); watching = null; seen = now;
    measure();
    if (now && typeof ResizeObserver !== 'undefined') { watching = new ResizeObserver(measure); watching.observe(now); }
};
onMounted(follow);
onUpdated(follow);
onBeforeUnmount(() => watching?.disconnect());
const least = computed(() => props.stands - GAP);
const high = computed(() => (isWide.value ? Math.max(least.value, tall.value) : least.value));
/** Where it stands takes the corner of the head on a page of its own. */
const corner = computed(() => [560, high.value + GAP]);
</script>

<template>
  <header ref="host" class="rec" :class="{ 'is-wide': isWide, 'rec--stands': $slots.standing, 'rec--high': $slots.standing && standsHigh }" :style="{ '--stands': `${high}px`, '--least': `${least}px` }">
    <Piece class="rec__piece" :hue="hue" :cuts="opens ? { te: BUTTON } : {}" :grips="$slots.standing ? { [standsHigh ? 'te' : 'be']: corner } : {}">
      <p v-if="back" class="rec__back">
        <RouterLink :to="back"><UiIcon name="chevron" class="rec__mark" :size="16" />{{ backLabel }}</RouterLink>
      </p>
      <div class="rec__top">
        <div class="rec__is">
          <p v-if="kind" class="rec__kind">{{ kind }}</p>
          <component :is="`h${level}`" class="rec__name"><bdi>{{ name }}</bdi></component>
          <p v-if="under" class="rec__under"><bdi>{{ under }}</bdi></p>
        </div>
        <div v-if="$slots.acts || turns" class="rec__acts" :class="{ 'rec__acts--cut': opens }">
          <slot name="acts" />
          <div v-if="turns" class="rec__turns">
            <span class="rec__at num">{{ n(turns.at) }}/{{ n(turns.of) }}</span>
            <template v-for="way in ways" :key="way.key">
              <RouterLink v-if="typeof way.to === 'string'" class="rec__turn" :to="way.to" :aria-label="way.label" :title="way.label"><UiIcon :name="way.icon" :size="18" /></RouterLink>
              <button v-else type="button" class="rec__turn" :disabled="!way.to" :aria-label="way.label" :title="way.label" @click="way.to?.()"><UiIcon :name="way.icon" :size="18" /></button>
            </template>
          </div>
        </div>
      </div>
      <div v-if="$slots.figure || $slots.beside || facts.length" class="rec__foot" :class="{ 'rec__foot--beside': $slots.beside }">
        <div v-if="$slots.figure" class="rec__figure">
          <p v-if="figureLabel" class="rec__label">{{ figureLabel }}</p>
          <p class="rec__value"><slot name="figure" /></p>
          <p v-if="$slots.says" class="rec__says"><slot name="says" /></p>
        </div>
        <div v-if="$slots.beside" class="rec__beside"><slot name="beside" /></div>
        <dl v-if="facts.length" class="rec__told">
          <div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><FigureText v-if="fact.metric" :metric="fact.metric" :kind="fact.kind ?? 'money'" /><bdi v-else>{{ fact.value }}</bdi> <ChangeBadge v-if="fact.change" class="rec__moved" v-bind="fact.change" /><strong v-if="fact.late" class="rec__late"><UiIcon name="alert" :size="14" />{{ fact.late }}</strong></dd></div>
        </dl>
      </div>
      <div v-if="$slots.course" class="rec__course"><slot name="course" /></div>
      <template v-if="opens" #cut><RoundWay :to="opens" :label="t('record.openAlone')" on /></template>
    </Piece>
    <Piece v-if="$slots.standing" ref="standing" class="rec__standing" :class="{ 'on-signal': standsIn === 'lime' }" :hue="standsIn"><slot name="standing" /></Piece>
  </header>
</template>

<style scoped>
.rec { position: relative; display: grid; gap: var(--frame-gap); min-width: 0; }
.rec__piece { display: flex; flex-direction: column; gap: var(--space-4); padding: var(--space-4) var(--space-5) var(--space-5); }
.rec__back { margin: 0 0 calc(var(--space-3) * -1); font-size: var(--type-1); }
.rec__back a { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 32px; color: var(--text-2); text-decoration: none; }
.rec__back a:hover { text-decoration: underline; }
html:not([dir='rtl']) .rec__mark { transform: scaleX(-1); }
.rec__top { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3) var(--space-4); }
.rec__is { flex: 1 1 auto; min-width: 0; }
.rec__kind { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.rec__name { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.rec__under { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.rec__acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); }
.rec__acts--cut { margin-inline-end: var(--space-7); }
.rec__turns { display: flex; align-items: center; gap: var(--space-1); }
.rec__at { padding-inline: var(--space-1); font-size: var(--type-0); color: var(--text-2); }
.rec__turn { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.rec__turn:hover:not(:disabled) { background: var(--bone); color: var(--on-bone); }
.rec__turn:disabled { opacity: 0.45; cursor: default; }
.rec__foot { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-3) var(--space-6); margin-block-start: auto; }
.rec__label { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.rec__value { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); white-space: nowrap; }
.rec__value :deep(.fig__after), .rec__value :deep(.fig__code) { font-size: max(0.5em, var(--type-0)); }
.rec__says { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); max-inline-size: 60ch; margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.rec__moved { font-size: var(--type-0); }
.rec__told { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.rec__told dt { font-size: var(--type-0); color: var(--text-2); }
.rec__told dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.rec__late { display: inline-flex; align-items: center; gap: var(--space-1); margin-inline-start: var(--space-1); padding: 0 var(--space-2); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); white-space: nowrap; }
/* Where more than a word is said beside the figure, both begin on one line and what is said may run on. */
.rec__foot--beside { align-items: flex-start; justify-content: flex-start; }
.rec__beside { flex: 1 1 16rem; display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); min-width: 0; color: var(--text); }
.rec__course { min-width: 0; }
.rec__standing { padding: var(--space-4) var(--space-5); }
.is-wide .rec__piece { min-block-size: 256px; }
.is-wide.rec--stands .rec__piece { min-block-size: max(256px, calc(var(--stands) + 104px)); }
/* A record without a figure is its name, and no taller than its corner asks for. */
.is-wide .rec__piece:not(:has(> .rec__foot)) { min-block-size: 0; }
.is-wide.rec--stands .rec__piece:not(:has(> .rec__foot)) { min-block-size: calc(var(--stands) + 96px); }
.is-wide .rec__name { font-size: var(--figure-large); }
.is-wide .rec__value { font-size: var(--figure-lead); }
.is-wide.rec--stands .rec__standing { position: absolute; inset-block-end: 0; inset-inline-end: 0; inline-size: 550px; min-block-size: var(--least); display: grid; align-content: center; }
.is-wide.rec--stands :is(.rec__foot, .rec__course) { max-inline-size: calc(100% - 580px); }
.is-wide.rec--high .rec__standing { inset-block: 0 auto; }
.is-wide.rec--high .rec__top { max-inline-size: calc(100% - 580px); }
.is-wide.rec--high .rec__course { max-inline-size: none; }
@media (max-width: 640px) {
    .rec__piece { gap: var(--space-3); padding: var(--space-4); }
    /* What it is, how much, then what can be done about it, then its course: the figure is met before the acts. */
    .rec__top { display: contents; }
    .rec__foot { order: 1; margin-block-start: 0; }
    .rec__acts { order: 2; justify-content: flex-start; margin-inline-end: 0; }
    .rec__course { order: 3; }
    .rec__is:has(+ .rec__acts--cut) { padding-inline-end: var(--space-7); }
    .rec__value { font-size: var(--figure-large); }
    .rec__standing { padding: var(--space-4); }
    .rec__at { display: none; }
}
/* On black ground a black button has no edge: there it is of the block it belongs to. */
html[data-theme='dark'] .rec :deep(.way--on) { --way-a: var(--fill-a); --way-b: var(--fill-b); --way-ink: var(--on); }
</style>
