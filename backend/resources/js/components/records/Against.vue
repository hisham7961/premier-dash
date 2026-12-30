<script setup>
/*
 * The answers of a statement against the period before it: one thick lane for this period and a thin quiet one under it for the period
 * before, on one scale, with both figures at the end. What is under nought is coral and says so with its sign.
 *
 *     <Against :label="…" :items="[{ key, name, now, before, currency }]" :now-name="…" :before-name="…" hue="violet" />
 *
 * Both figures are the server's own. A period the server did not state has no lane, and its figure is left out. No difference is worked out
 * here: the lanes let it be seen, and the statement under them has both columns.
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';
import { formatDecimal } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    nowName: { type: String, required: true },
    beforeName: { type: String, default: null },
    hue: { type: String, default: 'violet' },
});
const { locale } = useI18n();
const top = computed(() => Math.max(1e-9, ...props.items.flatMap((one) => [Math.abs(known(one.now) ?? 0), Math.abs(known(one.before) ?? 0)])));
const wide = (value) => (known(value) === null ? null : `${Math.max(1.5, (Math.abs(known(value)) / top.value) * 100)}%`);
const say = (value) => formatDecimal(String(value), { compact: true, decimals: 1, locale: locale.value });
const isUnder = (value) => (known(value) ?? 0) < 0;
</script>

<template>
  <div class="against" :class="`hue-${hue}`">
    <ul class="against__lanes" :aria-label="label">
      <li v-for="(one, n) in items" :key="one.key" :class="{ 'hue-coral': isUnder(one.now) }" :style="{ '--n': n }">
        <span class="against__name">{{ one.name }}</span>
        <span class="against__bed" aria-hidden="true">
          <i v-if="wide(one.now)" class="against__now" :style="{ inlineSize: wide(one.now) }" />
          <i v-if="wide(one.before)" class="against__before" :style="{ inlineSize: wide(one.before) }" />
        </span>
        <span class="against__say"><strong v-if="known(one.now) !== null" class="num">{{ say(one.now) }}</strong><small v-if="known(one.before) !== null" class="num">{{ say(one.before) }}</small></span>
      </li>
    </ul>
    <p class="against__key"><i class="is-now" aria-hidden="true" />{{ nowName }}<template v-if="beforeName"><i class="is-before" aria-hidden="true" />{{ beforeName }}</template></p>
  </div>
</template>

<style scoped>
.against { min-inline-size: 0; }
.against__lanes { display: grid; grid-template-columns: minmax(96px, auto) minmax(0, 1fr) auto; gap: var(--space-2) var(--space-3); margin: 0; padding: 0; list-style: none; }
.against__lanes li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.against__name { max-inline-size: 22ch; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); }
.against__bed { display: grid; gap: var(--space-1); min-inline-size: 0; }
.against__now { display: block; block-size: 18px; border-radius: var(--corner-inner); background: linear-gradient(90deg, var(--hue-deep), var(--hue) 54%, var(--hue-lit)); }
html:not([dir='rtl']) .against__now { background: linear-gradient(270deg, var(--hue-deep), var(--hue) 54%, var(--hue-lit)); }
.against__before { display: block; block-size: 6px; border-radius: var(--corner-pill); background: var(--rest); }
.against__say { display: grid; justify-items: end; line-height: var(--leading-tight); }
.against__say strong { font-size: var(--type-3); font-weight: var(--weight-lead); }
.against__say small { font-size: var(--type-0); color: var(--text-3); }
.against__key { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-0); color: var(--text-3); }
.against__key i { inline-size: 18px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.against__key .is-before { block-size: 6px; margin-inline-start: var(--space-3); background: var(--rest); }
@media (max-width: 640px) { .against__lanes { grid-template-columns: minmax(0, 1fr) auto; } .against__bed { grid-column: 1 / -1; grid-row: 2; } .against__say { display: flex; align-items: baseline; gap: var(--space-2); } }
@media (prefers-reduced-motion: no-preference) { .against__lanes li { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } }
</style>
