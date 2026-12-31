<script setup>
/*
 * The limits of this month on one measure: each bar is what is used of it, hatched where it is an estimate, and one line through all of them
 * is how much of the month is over. A bar that is past the line is used faster than the month goes. What has no share of a month (one of a
 * run, of a day, one that is not shown) is told in words under them. Whether a limit is near its end is the word of the server. With the slot
 * `more` the name of a limit that is there by `opens` is pressed, and what belongs to it opens under its bar.
 */
import { computed, ref, useId } from 'vue';
import LimitRows from './LimitRows.vue';
import MoneyText from '../../MoneyText.vue';
import UiIcon from '../../UiIcon.vue';
import Stretch from '../../marks/Stretch.vue';
import { digitsOfLimit, keyOfLimit, monthGone, shareOf, writtenLimit } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    limits: { type: Array, required: true },
    now: { type: Date, default: () => new Date() },
});
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.limits.${key}`, words);

/** In the first days of a month the word hangs over the bar and not beside it, where a small window has no room for it. */
const EARLY = 20;
const HUES = { near: 'amber', used_up: 'coral' };
const isDrawn = (one) => one.window === 'month' && one.share !== null && one.begins_again !== null;
const drawn = computed(() => props.limits.filter(isDrawn).map((one) => {
    const full = Math.min(100, shareOf(one.taken, one.limit));
    const open = Number(one.taken) > 0 ? full * Math.min(1, Number(one.estimated ?? 0) / Number(one.taken)) : 0;

    return { ...one, key: keyOfLimit(one), hue: HUES[one.state] ?? 'azure', sure: full - open, open, isMoney: (one.unit ?? 'money') === 'money' };
}));
const others = computed(() => props.limits.filter((one) => !isDrawn(one)));
const month = computed(() => (drawn.value.length === 0 ? null : monthGone(drawn.value[0].begins_again, props.now)));
const again = computed(() => drawn.value[0]?.begins_again ?? null);
const id = useId();
const isOpen = ref(null);
const left = (one) => writtenLimit(one, one.left, locale.value, tn);
</script>

<template>
  <div class="limits">
    <template v-if="drawn.length > 0">
      <p class="limits__head"><b>{{ t('workforce.cost.windowNames.month') }}</b> <span>{{ isolateFigures(say('opensAgain', { day: formatDate(again, locale) })) }}</span></p>
      <ul class="limits__rows" :class="{ 'limits__rows--timed': month !== null }">
        <li v-for="(one, n) in drawn" :key="one.key">
          <p class="limits__name"><button v-if="$slots.more && one.opens" type="button" :aria-expanded="isOpen === one.key" :aria-controls="isOpen === one.key ? `${id}-${n}` : null" @click="isOpen = isOpen === one.key ? null : one.key"><UiIcon name="chevron" class="limits__sign mirror" :size="16" /><bdi>{{ inLocale(one, 'name', locale) }}</bdi></button><bdi v-else>{{ inLocale(one, 'name', locale) }}</bdi><small v-if="!one.isMoney">{{ t(`workforce.cost.units.${one.unit}`) }}</small></p>
          <span class="limits__bar">
            <span class="limits__track"><Stretch v-if="one.sure > 0" look="full" :hue="one.hue" :round="7" :style="{ inlineSize: `max(6px, ${one.sure}%)` }" /><Stretch v-if="one.open > 0" look="open" :hue="one.hue" :round="7" :style="{ inlineSize: `max(6px, ${one.open}%)` }" /></span>
            <i v-if="month !== null" class="limits__now" :style="{ insetInlineStart: `${month}%` }"><b v-if="n === 0" :class="{ 'is-early': month < EARLY }">{{ say('today') }}</b></i>
          </span>
          <p class="limits__left">
            <template v-if="one.state === 'used_up'"><b class="is-over">{{ say('overWord') }}</b></template>
            <template v-else><b>{{ isolateFigures(say('leftWord', { amount: left(one) })) }}</b></template>
            <small><MoneyText v-if="one.isMoney" :value="one.taken" currency="USD" :decimals="digitsOfLimit(one.limit, one.taken, one.left)" :show-currency="false" /><template v-else>{{ formatNumber(one.taken, { locale }) }}</template> {{ isolateFigures(say('ofAll', { limit: writtenLimit(one, one.limit, locale, tn) })) }}</small>
            <small v-if="one.state === 'near'" class="is-near">{{ say('near') }}</small>
          </p>
          <div v-if="$slots.more && one.opens && isOpen === one.key" :id="`${id}-${n}`" class="limits__more"><slot name="more" :limit="one" /></div>
        </li>
      </ul>
      <p v-if="drawn.some((one) => one.open > 0)" class="limits__key"><Stretch look="open" hue="azure" :round="4" /> {{ say('hatched') }}</p>
    </template>
    <LimitRows v-if="others.length > 0" :limits="others" />
  </div>
</template>

<style scoped>
.limits { container-type: inline-size; display: grid; min-inline-size: 0; inline-size: 100%; gap: var(--space-4); }
.limits p { margin: 0; }
.limits__head { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-3); }
.limits__head b { font-weight: var(--weight-name); color: var(--text-2); }
.limits__rows { display: grid; margin: 0; padding: 0; list-style: none; }
.limits__rows--timed { padding-block-start: var(--space-5); }
.limits__rows li { display: grid; grid-template-columns: minmax(130px, 3fr) minmax(0, 6fr) minmax(150px, 3fr); gap: var(--space-5); align-items: center; min-height: 72px; }
.limits__name { display: grid; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.limits__name small, .limits__left small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.limits__name button { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding: 0; border: 0; font: inherit; text-align: start; color: inherit; background: none; cursor: pointer; }
.limits__sign { flex: none; color: var(--text-3); }
.limits__name button[aria-expanded='true'] .limits__sign { transform: rotate(90deg); }
.limits__more { grid-column: 1 / -1; padding-block-end: var(--space-4); }
.limits__bar { position: relative; display: grid; align-self: stretch; align-items: center; }
.limits__track { display: flex; gap: var(--space-1); block-size: 28px; background: var(--up); border-radius: var(--corner-small); overflow: hidden; }
.limits__track > * { flex: none; block-size: 100%; }
.limits__now { position: absolute; inset-block: 0; inline-size: 2px; background: var(--text); font-style: normal; }
.limits__now b { position: absolute; inset-block-end: 100%; inset-inline-end: -1px; padding: 0 var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); white-space: nowrap; color: var(--page); background: var(--text); border-radius: var(--corner-small); border-end-end-radius: 0; }
.limits__now b.is-early { inset-inline: -1px auto; border-end-end-radius: var(--corner-small); border-end-start-radius: 0; }
.limits__left { display: grid; padding-block: var(--space-2); font-size: var(--type-2); font-variant-numeric: tabular-nums; }
.limits__left b { font-weight: var(--weight-name); }
.limits__left .is-near { color: var(--amber-ink); }
.limits__left .is-over { color: var(--coral-ink); }
.limits__key { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.limits__key svg { flex: none; inline-size: 24px; block-size: 12px; }
@container (max-width: 560px) {
    .limits__rows--timed { padding-block-start: 0; }
    .limits__rows li { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); }
    .limits__bar { grid-row: 2; grid-column: 1 / -1; block-size: 40px; }
    .limits__rows--timed li:first-child .limits__bar { margin-block-start: var(--space-5); }
    .limits__left { justify-items: end; text-align: end; }
}
</style>
