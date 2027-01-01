<script setup>
/*
 * How soon work goes on by each plan, against how long the company can be without the thing: a column up to the time the plan promises, hatched as
 * long as nobody has tried it, and across it the line of what was said to be bearable. What of a column stands over that line is coral. A plan with
 * no agreed time is an outline. The heights grow by hour, day and week and not by minutes, so that an hour and a fortnight both can be seen. Where
 * it is narrow the columns lie down.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { useWidth } from '../../charts/width.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';
import { away, toward } from '../../../lib/pointed.js';

const props = defineProps({
    /** `[{ key, name, to, back, bears, isTried }]`, `back` and `bears` in minutes or null. */
    plans: { type: Array, required: true },
    near: { type: [Number, String], default: null },
});
const emit = defineEmits(['update:near']);
const { t } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const { span } = useSpans();
const host = ref(null);
const width = useWidth(host, 800);
const isLying = computed(() => width.value < Math.max(520, props.plans.length * 116));

const LINES = [[60, 'hour'], [1440, 'day'], [10_080, 'week'], [43_200, 'month']];
const told = computed(() => props.plans.flatMap(({ back, bears }) => [back, bears]).filter((one) => one > 0));
const least = computed(() => Math.min(60, ...told.value) / 3);
const most = computed(() => Math.max(1440, ...told.value) * 1.2);
const farOf = (minutes) => (minutes > 0 ? (Math.log(Math.max(minutes, least.value) / least.value) / Math.log(most.value / least.value)) * 100 : 0);
const lines = computed(() => LINES.filter(([minutes]) => minutes > least.value && minutes < most.value).map(([minutes, key]) => ({ key, at: farOf(minutes) })));
const columns = computed(() => props.plans.map((one) => {
    const [back, bears] = [farOf(one.back), one.bears > 0 ? farOf(one.bears) : null];
    const isLate = bears !== null && one.back > one.bears;

    return { ...one, held: isLate ? bears : back, late: isLate ? back - bears : 0, limit: bears, isLate };
}));
</script>

<template>
  <div ref="host" class="back" :class="{ 'is-lying': isLying }" v-on="away(() => { emit('update:near', null); })">
    <div v-if="!isLying" class="back__lines" aria-hidden="true"><span v-for="line in lines" :key="line.key" :style="{ insetBlockEnd: `${line.at}%` }"><b>{{ word(`rings.${line.key}`) }}</b></span></div>
    <ol :style="{ '--n': plans.length }">
      <li v-for="one in columns" :key="one.key" :class="{ 'is-far': near !== null && near !== one.key }" v-on="toward(() => { emit('update:near', one.key); })">
        <div class="back__field" :dir="isLying ? 'ltr' : null" aria-hidden="true">
          <Stretch v-if="one.back === null" class="back__part" look="empty" :round="8" :style="{ flexBasis: '18%' }" />
          <template v-else>
            <Stretch class="back__part" :look="one.isTried ? 'full' : 'open'" hue="teal" :round="8" :style="{ flexBasis: `${one.held}%` }" />
            <Stretch v-if="one.late > 0" class="back__part" :look="one.isTried ? 'full' : 'open'" hue="coral" :round="8" :style="{ flexBasis: `${one.late}%` }" />
          </template>
          <i v-if="one.limit !== null" :style="isLying ? { insetInlineStart: `${one.limit}%` } : { insetBlockEnd: `${one.limit}%` }" />
        </div>
        <div class="back__says">
          <p class="back__name"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName></p>
          <p class="back__time">{{ one.back === null ? word('notAgreed') : span(one.back) }}</p>
          <p v-if="one.bears" :class="{ 'is-late': one.isLate }">{{ word('bearsOnly', { span: span(one.bears) }) }}</p>
        </div>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.back { position: relative; }
.back ol { display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.back li.is-far { --text: var(--text-2); }
.back li.is-far .back__field { opacity: .45; }
.back__lines { position: absolute; inset-inline: 0; inset-block-start: 0; block-size: 230px; }
.back__lines span { position: absolute; inset-inline: 0; border-block-end: 1px solid var(--border); }
.back__lines b { position: absolute; inset-inline-end: 0; inset-block-end: 2px; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-head); color: var(--text-2); }
.back__field { transition: opacity var(--time-quick); position: relative; display: flex; flex-direction: column-reverse; gap: var(--space-1); block-size: 230px; }
.back__part { flex: 0 1 auto; inline-size: min(100%, 88px); }
.back__field i { position: absolute; inset-inline-start: calc(-1 * var(--space-1)); inline-size: min(calc(100% + var(--space-2)), 96px); block-size: 3px; transform: translateY(50%); background: var(--text); border-radius: var(--corner-mark); }
.back p { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.back__says { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); }
.back .back__name { font-weight: var(--weight-name); color: var(--text); }
.back .back__time { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.back .is-late { color: var(--coral-ink); }
.is-lying ol { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.is-lying li { display: flex; flex-direction: column-reverse; gap: var(--space-2); }
.is-lying .back__says { margin: 0; }
.is-lying .back__field { flex-direction: row; block-size: 26px; background: var(--up); border-radius: var(--corner-mark); }
.is-lying .back__part { inline-size: auto; block-size: 100%; }
.is-lying .back__field i { inset-block: calc(-1 * var(--space-1)); inset-inline-start: auto; inline-size: 3px; block-size: auto; transform: translateX(-50%); }
</style>
