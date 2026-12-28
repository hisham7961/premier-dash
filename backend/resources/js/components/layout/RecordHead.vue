<script setup>
/*
 * The first screen of a record: what it is, where it stands, and what to do about it.
 *
 *     <RecordHead :kind="t('orders.number')" :name="order.number" :under="order.customer.name" hue="violet"
 *                 :figure-label="t('orders.amount')" :told="[{ key, label, value }]" back-to="/orders" :back-label="t('orders.title')" :alone="'/orders/7'">
 *         <template #figure><FigureText … /></template>
 *         <template #standing><Way … /></template>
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
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import Piece from './Piece.vue';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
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
    /** Two or three things said of it in the head: `[{ key, label, value }]`. What the server did not send is left out. */
    told: { type: Array, default: () => [] },
    backTo: { type: [String, Object], default: null },
    backLabel: { type: String, default: null },
    /** Its own page, for a record that is read beside its list. */
    alone: { type: String, default: null },
    level: { type: Number, default: 1 },
});

const { t, locale } = useI18n();
const openable = useOpenable();
const turns = useTurns();
const back = computed(() => (props.backTo ? openable(props.backTo) : null));
const opens = computed(() => (props.alone ? openable(props.alone) : null));
const facts = computed(() => props.told.filter((fact) => fact && fact.value !== null && fact.value !== undefined && fact.value !== ''));
const ways = computed(() => [
    { key: 'before', to: turns.value?.before, icon: 'up', label: t('records.before') },
    { key: 'after', to: turns.value?.after, icon: 'down', label: t('records.after') },
]);
const n = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
const BUTTON = [62, 62];
/** Where it stands takes the corner of the head on a page of its own. */
const CORNER = [560, 134];
</script>

<template>
  <header class="rec" :class="{ 'rec--alone': level === 1, 'rec--stands': $slots.standing }">
    <Piece class="rec__piece" :hue="hue" :cuts="opens ? { te: BUTTON } : {}" :grips="level === 1 && $slots.standing ? { be: CORNER } : {}">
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
      <div v-if="$slots.figure || facts.length" class="rec__foot">
        <div v-if="$slots.figure" class="rec__figure">
          <p v-if="figureLabel" class="rec__label">{{ figureLabel }}</p>
          <p class="rec__value"><slot name="figure" /></p>
        </div>
        <dl v-if="facts.length" class="rec__told">
          <div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
        </dl>
      </div>
      <template v-if="opens" #cut><RouterLink class="rec__own" :to="opens" :aria-label="t('record.openAlone')" :title="t('record.openAlone')"><UiIcon name="opens" class="mirror" :size="20" /></RouterLink></template>
    </Piece>
    <Piece v-if="$slots.standing" class="rec__standing"><slot name="standing" /></Piece>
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
.rec__name { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); letter-spacing: -0.02em; line-height: var(--leading-head); overflow-wrap: anywhere; }
.rec__under { margin: 2px 0 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.rec__acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); }
.rec__acts--cut { margin-inline-end: 52px; }
.rec__turns { display: flex; align-items: center; gap: var(--space-1); }
.rec__at { padding-inline: var(--space-1); font-size: var(--type-0); color: var(--text-2); }
.rec__turn { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.rec__turn:hover:not(:disabled) { background: var(--bone); color: var(--on-bone); }
.rec__turn:disabled { opacity: 0.45; cursor: default; }
.rec__own { display: grid; place-items: center; border-radius: var(--corner-pill); background: var(--graphite-to); color: var(--graphite-on); transition: transform var(--time-quick) var(--spring); }
@media (hover: hover) { .rec__own:hover { transform: scale(1.06); } }
.rec__foot { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-3) var(--space-6); margin-block-start: auto; }
.rec__label { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.rec__value { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); letter-spacing: -0.035em; line-height: var(--leading-tight); white-space: nowrap; }
.rec__value :deep(.fig__after), .rec__value :deep(.fig__code) { font-size: 0.5em; letter-spacing: 0; }
.rec__told { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.rec__told dt { font-size: var(--type-0); color: var(--text-2); }
.rec__told dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.rec__standing { padding: var(--space-4) var(--space-5); }
@media (min-width: 1240px) {
    .rec--alone .rec__piece { min-block-size: 256px; }
    .rec--alone .rec__name { font-size: var(--figure-large); }
    .rec--alone .rec__value { font-size: var(--figure-lead); }
    .rec--alone.rec--stands .rec__standing { position: absolute; inset-block-end: 0; inset-inline-end: 0; inline-size: 550px; block-size: 124px; }
    .rec--alone.rec--stands .rec__foot { max-inline-size: calc(100% - 580px); }
}
@media (max-width: 640px) {
    .rec__piece { gap: var(--space-3); padding: var(--space-4); }
    .rec__top { flex-wrap: wrap; }
    .rec__value { font-size: var(--figure-large); }
    .rec__standing { padding: var(--space-4); }
    .rec__at { display: none; }
}
</style>
