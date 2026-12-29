<script setup>
/*
 * What a document comes to: its amounts one under another, the one that decides last and large, and over them one bar that is the whole
 * of it in its parts.
 *
 *     <Sums :lines="[{ key, label, value, leads }]" :parts="[{ key, value, hue, isOpen }]" :whole="invoice.amount_total" :currency="…" :decimals="precision" />
 *
 * Every figure is the server's own; nothing is added up here. `parts` are drawn against `whole`, and what none of them covers is drawn in
 * `restHue`: of an invoice the part that is still owed is hatched, and what is left of the bar has been paid. `isOther` is a line in another
 * currency, which stands apart and says its own code.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';

const props = defineProps({
    lines: { type: Array, required: true },
    parts: { type: Array, default: () => [] },
    whole: { type: [String, Number], default: null },
    restHue: { type: String, default: 'violet' },
    currency: { type: String, default: null },
    decimals: { type: Number, default: null },
});
const drawn = computed(() => {
    const whole = Math.abs(Number(props.whole));
    if (props.parts.length === 0 || !(whole > 0)) return [];
    const parts = props.parts.map((one) => ({ ...one, of: Math.min(1, Math.abs(Number(one.value ?? 0)) / whole) })).filter(({ of }) => of > 0);
    const rest = 1 - parts.reduce((sum, { of }) => sum + of, 0);

    /* One part alone is the whole, and a bar of it would say nothing the figure does not. */
    return parts.length + (rest > 0.001 ? 1 : 0) < 2 ? [] : [...(rest > 0.001 ? [{ key: 'rest', hue: props.restHue, of: rest }] : []), ...parts];
});
</script>

<template>
  <div class="sums">
    <div v-if="drawn.length" class="sums__bar" aria-hidden="true"><i v-for="part in drawn" :key="part.key" :class="[`hue-${part.hue}`, { 'is-open': part.isOpen }]" :style="{ flexGrow: part.of }" /></div>
    <dl class="sums__lines">
      <div v-for="line in lines" :key="line.key" :class="{ 'is-leading': line.leads, 'is-other': line.isOther }">
        <dt><i v-if="line.hue" class="sums__key" :class="[`hue-${line.hue}`, { 'is-open': line.isOpen }]" aria-hidden="true" />{{ line.label }}</dt>
        <dd class="figure-column"><FigureText :value="line.value" :currency="line.currency ?? currency" :decimals="line.decimals ?? decimals" :show-currency="Boolean(line.isOther)" /></dd>
      </div>
    </dl>
  </div>
</template>

<style scoped>
.sums { display: grid; gap: var(--space-4); }
.sums__bar { display: flex; gap: var(--space-1); block-size: 44px; }
.sums__bar i { flex: 1 1 0; min-inline-size: 6px; border-radius: var(--corner-inner); background: linear-gradient(180deg, var(--hue), var(--hue-deep)); }
.sums__bar .is-open, .sums__key.is-open { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); box-shadow: inset 0 0 0 1.5px var(--hue); }
.sums__key { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.sums__lines { display: grid; gap: var(--space-2); margin: 0; }
.sums__lines > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.sums__lines dt { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.sums__lines dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); }
.is-leading { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
/* One line, over what it all comes to. */
.is-leading ~ .is-leading { padding-block-start: 0; border: 0; }
.is-leading dt { font-weight: var(--weight-name); color: var(--text); }
.is-leading dd { font-size: var(--figure-small); font-weight: var(--weight-lead); }
.is-other { padding-block-start: var(--space-2); }
</style>
