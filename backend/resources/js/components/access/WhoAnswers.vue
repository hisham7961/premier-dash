<script setup>
/*
 * What is asked, who is asked for it and in which order, and whose they are: three columns, and a line from every question to each model
 * that may answer it and on to its provider. The one asked first is a whole line, the next ones are broken. How far a question or a
 * provider goes is a ladder of four rungs, with its word beside it.
 *
 *     <WhoAnswers :asks="[{ key, name, level, order: [modelKey], … }]" :models="[{ key, of: providerKey }]" :providers="[{ key, level, reaches }]">
 *         <template #ask="{ one }"> … </template>  <template #model="{ one }"> … </template>  <template #provider="{ one }"> … </template>
 *         <template #ask-foot> … </template>       what adds to a column stands at its foot
 *     </WhoAnswers>
 *
 * Where there is no room for lines the columns stand under each other, and the order is said in words by whoever fills them.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    asks: { type: Array, required: true },
    models: { type: Array, required: true },
    providers: { type: Array, required: true },
    /** The names of the three columns, and of the two kinds of line. */
    words: { type: Object, required: true },
});
const RUNGS = ['public', 'internal', 'confidential', 'restricted'];
const rung = (level) => RUNGS.indexOf(level) + 1;
const host = ref(null);
const lines = ref([]);
let sized = null;

function measure() {
    if (!host.value?.getBoundingClientRect) return;
    const box = host.value.getBoundingClientRect();
    const boxOf = (kind, key) => [...host.value.querySelectorAll(`[data-${kind}]`)].find((one) => one.dataset[kind] === String(key))?.getBoundingClientRect();
    const join = (from, to, at) => {
        if (!from || !to) return null;
        const forward = to.left > from.left;
        const [x1, x2] = [(forward ? from.right : from.left) - box.left, (forward ? to.left : to.right) - box.left];
        const [y1, y2] = [from.top + from.height / 2 - box.top, to.top + to.height / 2 - box.top];
        if (Math.abs(x2 - x1) < 24 || (forward ? x2 < x1 : x2 > x1)) return null;
        const half = (x1 + x2) / 2;

        return { d: `M${x1.toFixed(1)} ${y1.toFixed(1)}C${half.toFixed(1)} ${y1.toFixed(1)} ${half.toFixed(1)} ${y2.toFixed(1)} ${x2.toFixed(1)} ${y2.toFixed(1)}`, later: at > 0 };
    };
    lines.value = [
        ...props.asks.flatMap(({ key, order }) => order.map((model, at) => join(boxOf('ask', key), boxOf('model', model), at))),
        ...props.models.map(({ key, of }) => join(boxOf('model', key), boxOf('provider', of), 0)),
    ].filter(Boolean);
}
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    sized = new ResizeObserver(measure);
    sized.observe(host.value);
});
onBeforeUnmount(() => sized?.disconnect());
watch(() => [props.asks, props.models, props.providers], measure, { flush: 'post' });
</script>

<template>
  <div class="who">
    <div ref="host" class="who__in">
      <svg class="who__lines" aria-hidden="true"><path v-for="(line, i) in lines" :key="i" :d="line.d" :class="{ 'is-later': line.later }" /></svg>
      <section v-for="[kind, all] in [['ask', asks], ['model', models], ['provider', providers]]" :key="kind" class="who__column">
        <h3>{{ words[kind] }}</h3>
        <ul v-if="all.length">
          <li v-for="one in all" :key="one.key" :data-ask="kind === 'ask' ? one.key : null" :data-model="kind === 'model' ? one.key : null" :data-provider="kind === 'provider' ? one.key : null" class="who__one" :class="{ 'is-off': one.isOff }">
            <slot :name="kind" :one="one" />
            <span v-if="one.level !== undefined" class="who__rungs" aria-hidden="true"><i v-for="n in 4" :key="n" :class="{ 'is-on': n <= rung(one.reaches ?? one.level), 'is-held': n <= rung(one.level) }" /></span>
          </li>
        </ul>
        <div class="who__foot"><slot :name="`${kind}-foot`" /></div>
      </section>
    </div>
    <p v-if="lines.some((line) => line.later)" class="who__key"><span><i aria-hidden="true" />{{ words.first }}</span><span><i class="is-later" aria-hidden="true" />{{ words.later }}</span></p>
  </div>
</template>

<style scoped>
.who { container-type: inline-size; }
.who__in { position: relative; display: grid; gap: var(--space-6); }
.who__lines { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; pointer-events: none; }
.who__lines path { fill: none; stroke: var(--teal-hue); stroke-width: 3; stroke-linecap: round; opacity: 0.85; }
.who__lines .is-later { stroke: var(--text-3); stroke-width: 2; stroke-dasharray: 2 7; }
.who__column { display: grid; align-content: start; gap: var(--space-3); min-inline-size: 0; }
.who__column h3 { margin: 0; color: var(--text-3); font-size: var(--type-1); font-weight: var(--weight-word); }
.who__column ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.who__one { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-3); min-block-size: 56px; box-sizing: border-box; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--well); }
.who__one.is-off { background: var(--hatched); }
.who__rungs { display: flex; align-items: flex-end; gap: var(--space-1); block-size: 20px; }
.who__rungs i { box-sizing: border-box; inline-size: 6px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 14%, transparent); }
.who__rungs i:nth-child(1) { block-size: 8px; } .who__rungs i:nth-child(2) { block-size: 12px; } .who__rungs i:nth-child(3) { block-size: 16px; } .who__rungs i:nth-child(4) { block-size: 20px; }
.who__rungs .is-held { background: transparent; box-shadow: inset 0 0 0 1.5px var(--teal-ink); }
.who__rungs .is-on { background: var(--teal-hue); box-shadow: none; }
.who__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0 0; color: var(--text-2); font-size: var(--type-1); }
.who__key span { display: flex; align-items: center; gap: var(--space-2); }
.who__key i { inline-size: 26px; border-block-start: 3px solid var(--teal-hue); }
.who__key .is-later { border-block-start: 2px dotted var(--text-3); }
@container (min-width: 760px) {
  .who__in { grid-template-columns: minmax(0, 3fr) minmax(0, 4fr) minmax(0, 4fr); column-gap: clamp(56px, 9cqi, 120px); }
}
</style>
