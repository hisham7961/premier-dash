<script setup>
/*
 * The limit that is nearest its end: whose it is, how much of it is used, what is left and until when, and the way to its budget. In the hue of how it stands.
 * While nothing of any limit is used none of them is near its end: what is left leads then, and the piece is called for that.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { digitsOfLimit, inDollars, monthGone, shareOf, writtenLimit } from '../../../lib/workforce/cost.js';
import { formatDate } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** A limit with a share. */
    limit: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    now: { type: Date, default: () => new Date() },
});
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.limits.${key}`, words);
const opens = useOpenable();
const way = computed(() => opens('/workforce/costs/budgets'));
const hue = computed(() => ({ near: 'amber', used_up: 'coral' }[props.limit.state] ?? 'azure'));
const name = computed(() => inLocale(props.limit, 'name', locale.value));
const isMoney = computed(() => (props.limit.unit ?? 'money') === 'money');
const share = computed(() => Math.min(100, shareOf(props.limit.taken, props.limit.limit)));
const isUntouched = computed(() => Number(props.limit.taken) === 0 && props.limit.state !== 'used_up');
/** What is charged is whole, and what of it is an estimate is hatched, as on the measure beside it. */
const sure = computed(() => (Number(props.limit.taken) > 0 ? share.value * (1 - Math.min(1, Number(props.limit.estimated ?? 0) / Number(props.limit.taken))) : 0));
/** A limit of the month is read against how much of the month is over. */
const month = computed(() => (props.limit.window === 'month' ? monthGone(props.limit.begins_again, props.now) : null));
</script>

<template>
  <Tile :hue="hue" :title="say(isUntouched ? 'whatIsLeft' : 'nearest')" :grips="grips">
    <div class="room" :class="{ 'room--untouched': isUntouched }">
      <p class="room__name"><bdi>{{ name }}</bdi></p>
      <div class="room__used">
        <b v-if="!isUntouched">{{ formatPercent(limit.share, { locale, decimals: 1 }) }}</b>
        <span class="room__bar" :class="{ 'room__bar--timed': month !== null }"><span class="room__track" aria-hidden="true"><i v-if="sure > 0" :style="{ inlineSize: `${sure}%` }" /><Stretch v-if="share > sure" look="inked" :round="10" :style="{ inlineSize: `${share - sure}%` }" /></span><span v-if="month !== null" class="room__now" :class="{ 'is-early': month < 30 }" :style="month < 30 ? { insetInlineStart: `${month}%` } : { insetInlineEnd: `${100 - month}%` }">{{ say('today') }}</span></span>
        <small v-if="isUntouched">{{ say('untouched') }}</small>
        <small v-else>{{ isolateFigures(`${writtenLimit(limit, limit.taken, locale, tn)} ${say('ofAll', { limit: writtenLimit(limit, limit.limit, locale, tn) })}`) }}<template v-if="share > sure">. {{ say('hatched') }}</template></small>
        <small v-if="limit.state === 'near'">{{ say('near') }}</small>
      </div>
      <p class="room__left">
        <b v-if="limit.state === 'used_up'">{{ say('overWord') }}</b>
        <template v-else><FigureText v-if="isMoney" :metric="inDollars(limit.left, digitsOfLimit(limit.limit, limit.taken, limit.left))" /><b v-else>{{ writtenLimit(limit, limit.left, locale, tn) }}</b></template>
        <span>{{ isolateFigures(say(limit.state === 'used_up' ? 'overBy' : 'leftUntil', { day: formatDate(limit.begins_again, locale) })) }}</span>
      </p>
      <UiButton v-if="way" variant="primary" :to="way">{{ say('change') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.room { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-4); }
.room p { margin: 0; }
.room .room__name { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.room__used { display: grid; gap: var(--space-3); inline-size: 100%; margin-block: auto; }
.room__used > b { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.room__track { display: flex; block-size: 44px; overflow: hidden; border: 2px solid currentColor; border-radius: var(--corner-small); }
.room__used small { font-size: var(--type-1); }
.room__bar { position: relative; display: block; }
.room__bar--timed { padding-block-start: var(--space-5); }
.room__now { position: absolute; inset-block: 0; padding-inline-end: var(--space-2); border-inline-end: 2px solid currentColor; font-size: var(--type-1); line-height: var(--leading-tight); font-weight: var(--weight-name); white-space: nowrap; }
.room__now.is-early { padding-inline: var(--space-2) 0; border-inline: 2px solid currentColor; border-inline-end: 0; }
.room__track > * { flex: none; block-size: 100%; }
.room__track i { background: currentColor; }
.room__left { display: grid; font-size: var(--type-2); }
.room__left > :first-child { font-size: var(--type-5); font-weight: var(--weight-figure); }
.room--untouched .room__left { order: 1; margin-block-start: auto; }
.room--untouched .room__left > :first-child { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.room--untouched .room__used { order: 2; margin-block: 0 auto; }
.room--untouched > :last-child:not(.room__left) { order: 3; }
</style>
