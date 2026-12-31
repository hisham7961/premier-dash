<script setup>
/*
 * What was found, each a ball over how well it fits, from not at all to altogether. What we said yes to is full, what waits for our answer is a
 * ring, what we left out is hatched; what cannot be measured stands apart at the side. A ball leads to its find.
 *
 *     <FitField :finds="[{ id, to, name, fit, answer: 'yes' | 'waits' | 'no' }]" :label :ends="[least, most]" :unknown :legend="[{ key, name }]" />
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useWidth } from '../../charts/width.js';

const props = defineProps({ finds: { type: Array, required: true }, label: { type: String, required: true }, ends: { type: Array, required: true }, unknown: { type: String, required: true }, legend: { type: Array, required: true } });
const host = ref(null);
const width = useWidth(host, 640);
const drawn = computed(() => {
    const unknown = props.finds.filter(({ fit }) => fit === null);
    const side = unknown.length > 0 ? 74 : 0;
    const most = Math.max(1, ...Object.values(Object.groupBy?.(props.finds, ({ fit }) => Math.round((fit ?? 0) / 4)) ?? { all: props.finds }).map(({ length }) => length));
    const wide = Math.max(14, Math.min(30, 210 / most));
    const room = width.value - side - wide;
    const stacks = new Map();
    const balls = [...props.finds].sort((one, other) => (one.answer === 'yes' ? 0 : 1) - (other.answer === 'yes' ? 0 : 1)).map((one) => {
        const slot = one.fit === null ? 'none' : Math.round(((one.fit / 100) * room) / (wide + 4));
        const height = stacks.get(slot) ?? 0;
        stacks.set(slot, height + 1);

        return { ...one, x: one.fit === null ? 20 : Math.min(room, slot * (wide + 4)) + side, y: height * (wide + 4) };
    });

    return { balls, wide, side, tall: Math.max(120, Math.max(1, ...stacks.values()) * (wide + 4) + 6) };
});
</script>

<template>
  <figure ref="host" class="fits">
    <ul :aria-label="label" :style="{ blockSize: `${drawn.tall}px` }">
      <li v-for="one in drawn.balls" :key="one.id" :style="{ left: `${one.x}px`, bottom: `${one.y}px` }"><RouterLink :to="one.to" :class="`is-${one.answer}`" :style="{ inlineSize: `${drawn.wide}px`, blockSize: `${drawn.wide}px` }" :title="one.name"><span class="sr-only">{{ one.name }}</span></RouterLink></li>
    </ul>
    <p class="fits__axis" aria-hidden="true"><span v-if="drawn.side" class="fits__unknown">{{ unknown }}</span><i /></p>
    <p class="fits__ends" :style="{ paddingInlineStart: `${drawn.side}px` }"><span>{{ ends[0] }}</span><span>{{ ends[1] }}</span></p>
    <figcaption><span v-for="one in legend" :key="one.key"><i :class="`is-${one.key}`" aria-hidden="true" />{{ one.name }}</span></figcaption>
  </figure>
</template>

<style scoped>
.fits { margin: auto 0 0; min-width: 0; }
.fits ul { position: relative; direction: ltr; margin: 0; padding: 0; list-style: none; }
.fits li { position: absolute; }
.fits a, .fits figcaption i { display: block; border-radius: 50%; }
.fits .is-yes { background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.fits .is-waits { box-shadow: inset 0 0 0 3px var(--sky-hue); }
.fits .is-no { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 5px); }
.fits a:hover { transform: scale(1.18); }
.fits__axis { display: flex; align-items: start; direction: ltr; margin: 0; }
.fits__axis i { flex: 1 1 0; block-size: 8px; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--ring-rest), var(--rest-lit)); }
.fits__unknown { inline-size: 74px; flex: none; font-size: var(--type-0); color: var(--text-3); }
.fits__ends { direction: ltr; display: flex; justify-content: space-between; margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-2); }
.fits figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.fits figcaption span { display: inline-flex; align-items: center; gap: var(--space-2); }
.fits figcaption i { inline-size: 14px; block-size: 14px; }
</style>
