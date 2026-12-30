<script setup>
/*
 * What presses in a center, round its one figure: every question of the center is a quarter, every matter a body in it. The more it
 * presses the further out it stands, its hue is its state and its size how many there are of it. What is not known is hatched and
 * small. No body stands on another: they give way along their ring. The figure or the gauge in the middle is the page's.
 *
 *     <Orbit :groups="[{ key, name, items: [{ key, name, state, count, say, to }] }]" :states="[{ key, name, hue }]" :label="…">…</Orbit>
 *
 * `states` go from what presses most to what presses least. Two to five groups; about eight matters in each.
 *
 * In a narrow place the bodies stand too near each other for a finger. With `each`, the name of a fold, the drawing is then a
 * picture alone and every matter is read by its name behind that fold, group by group: its state, and what is said of it.
 */
import { computed, ref } from 'vue';
import { useOpening } from '../charts/pointer.js';
import { groundOf, nameOf } from '../charts/looks.js';
import { settled } from './orbit.js';
import { known } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';
import FoldedPart from '../legal/FoldedPart.vue';

const props = defineProps({ groups: { type: Array, required: true }, states: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 430 }, largest: { type: Number, default: 48 }, each: { type: String, default: null } });
const { locale } = useI18n();
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 740);
const near = ref(null);
const isRtl = computed(() => locale.value === 'ar');
const slim = computed(() => width.value < 620);
/** Read by name behind a fold, and no longer by a touch on the body. */
const folded = computed(() => slim.value && props.each !== null);
const r = computed(() => Math.min(props.height / 2 - 30, slim.value ? width.value / 2 - 28 : width.value * 0.26));
const field = computed(() => ({ wide: slim.value ? width.value : r.value * 2 + 60, tall: slim.value ? r.value * 2 + 60 : props.height }));
const centre = computed(() => [field.value.wide / 2, field.value.tall / 2]);
/** Where each state stands: the first outermost, the last near the middle. */
const farOf = computed(() => new Map(props.states.map(({ key }, n) => [key, 1 - (n / Math.max(1, props.states.length - 1)) * 0.42])));
const hueOf = computed(() => new Map(props.states.map(({ key, hue }) => [key, nameOf(hue)])));
const place = (radius, turn) => { const a = (turn - 0.25) * 2 * Math.PI * (isRtl.value ? -1 : 1) + (isRtl.value ? Math.PI : 0); return [centre.value[0] + radius * Math.cos(a), centre.value[1] + radius * Math.sin(a)]; };
const share = computed(() => 1 / Math.max(1, props.groups.length));
const most = computed(() => Math.max(1, ...props.groups.flatMap(({ items }) => items.map(({ count }) => known(count) ?? 0))));
const bodies = computed(() => {
    const all = props.groups.flatMap((group, g) => {
        const rank = [...group.items].sort((a, b) => (farOf.value.get(b.state) ?? 0) - (farOf.value.get(a.state) ?? 0));

        return rank.map((one, n) => {
            // Every other one towards the other end of its part, so that neighbours in state are none in place.
            const spot = (n % 2 === 0 ? n / 2 : rank.length - 1 - (n - 1) / 2) + 0.5;
            const count = known(one.count);

            return { ...one, id: `${group.key}.${one.key}`, group: group.name, hue: hueOf.value.get(one.state) ?? null, count, far: r.value * (farOf.value.get(one.state) ?? 0.58), least: (g + 0.03) * share.value, most: (g + 0.97) * share.value, turn: (g + 0.07 + (spot / rank.length) * 0.86) * share.value, size: count === null ? 16 : 22 + Math.sqrt(count / most.value) * (Math.min(props.largest, r.value * 0.3) - 22) };
        });
    });

    return settled(all).map((one) => { const [x, y] = place(one.far, one.turn); return { ...one, x, y }; });
});
const rings = computed(() => [...new Set(farOf.value.values())]);
const cuts = computed(() => props.groups.map((_, g) => [place(r.value * 0.42, g * share.value), place(r.value * 1.08, g * share.value)]));
const told = computed(() => bodies.value.find(({ id }) => id === near.value) ?? null);
const stateName = (state) => props.states.find(({ key }) => key === state)?.name ?? '';
const counts = (group) => props.states.map((state) => ({ ...state, n: group.items.filter((one) => one.state === state.key).length })).filter(({ n }) => n > 0);
</script>

<template>
  <div ref="host" class="orbit" :class="{ 'orbit--slim': slim }" role="group" :aria-label="label">
    <div class="orbit__field" dir="ltr" :style="{ inlineSize: `${field.wide}px`, blockSize: `${field.tall}px` }">
      <svg :width="field.wide" :height="field.tall" aria-hidden="true">
        <circle v-for="(far, n) in rings" :key="far" :cx="centre[0]" :cy="centre[1]" :r="r * far" class="orbit__ring" :class="{ 'is-out': n === 0 }" />
        <line v-for="(cut, n) in cuts" :key="n" class="orbit__cut" :x1="cut[0][0]" :y1="cut[0][1]" :x2="cut[1][0]" :y2="cut[1][1]" />
      </svg>
      <component
        :is="folded ? 'span' : opens(one.to) ? 'router-link' : 'button'" v-for="(one, n) in bodies" :key="one.id" :type="folded || opens(one.to) ? null : 'button'" :to="folded ? undefined : opens(one.to) ?? undefined" class="orbit__body" :class="{ 'is-none': one.count === null, 'is-quiet': near !== null && near !== one.id, 'is-shown': folded }" :aria-hidden="folded ? 'true' : undefined"
        :style="{ left: `${one.x}px`, top: `${one.y}px`, inlineSize: `${one.size}px`, blockSize: `${one.size}px`, '--of': one.hue ? groundOf(one.hue) : 'var(--rest-lit)', '--ink-of': one.hue ? `var(--${one.hue}-on)` : 'var(--text)', '--n': n }"
        :aria-label="`${one.count !== null && one.size > 21 ? `${one.count} ` : ''}${one.group}. ${one.name}. ${stateName(one.state)}. ${one.say ?? ''}`" @pointerenter="near = one.id" @pointerleave="near = null" @focus="near = one.id" @blur="near = null"
      ><b v-if="one.count !== null && one.size > 21" class="num" aria-hidden="true">{{ one.count }}</b></component>
      <div class="orbit__middle" :style="{ left: `${centre[0]}px`, top: `${centre[1]}px`, inlineSize: `${r * 0.78}px` }"><slot :radius="r * 0.4" /></div>
      <p v-if="told" class="orbit__says mk-says" dir="auto" :style="{ left: `${Math.min(field.wide - 110, Math.max(110, told.x))}px`, top: `${told.y - told.size / 2 - 8}px` }" aria-hidden="true"><b>{{ told.name }}</b><em>{{ stateName(told.state) }}</em><span v-if="told.say">{{ told.say }}</span></p>
    </div>
    <FoldedPart v-if="folded" class="orbit__each" :label="each">
      <section v-for="group in groups" :key="group.key" class="orbit__named">
        <h3>{{ group.name }}</h3>
        <ul>
          <li v-for="one in group.items" :key="one.key">
            <svg width="12" height="12" aria-hidden="true"><circle cx="6" cy="6" r="6" :style="{ fill: hueOf.get(one.state) ? `var(--${hueOf.get(one.state)}-hue)` : 'url(#hatch-plain)' }" /></svg>
            <span><b dir="auto">{{ one.name }}</b><em>{{ stateName(one.state) }}</em><small v-if="one.say" dir="auto">{{ one.say }}</small></span>
          </li>
        </ul>
      </section>
    </FoldedPart>
    <section v-for="(group, g) in folded ? [] : groups" :key="group.key" class="orbit__side" :class="{ 'is-end': g >= Math.ceil(groups.length / 2) }" :style="slim ? null : { gridRow: (g < Math.ceil(groups.length / 2) ? g : groups.length - 1 - g) + 1 }">
      <h3>{{ group.name }}</h3>
      <ul><li v-for="state in counts(group)" :key="state.key"><svg width="12" height="12" aria-hidden="true"><circle cx="6" cy="6" r="6" :style="{ fill: state.hue ? `var(--${nameOf(state.hue)}-hue)` : 'url(#hatch-plain)' }" /></svg><b class="num">{{ state.n }}</b>{{ state.name }}</li></ul>
    </section>
  </div>
</template>

<style scoped>
.orbit { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); align-items: center; gap: var(--space-3) var(--space-2); }
.orbit__field { position: relative; grid-column: 2; grid-row: 1 / span 3; }
.orbit__field > svg { display: block; overflow: visible; }
.orbit__ring { fill: none; stroke: var(--rest-lit); stroke-width: 1.5; stroke-dasharray: 0.1 6; stroke-linecap: round; }
.orbit__ring.is-out { stroke-dasharray: none; stroke: var(--rest); stroke-width: 14; }
.orbit__cut { stroke: var(--fill-b); stroke-width: 8; stroke-linecap: round; }
.orbit__body { position: absolute; display: grid; place-items: center; padding: 0; border: 0; border-radius: 50%; translate: -50% -50%; background: var(--of); box-shadow: 0 0 0 3px var(--fill-b); color: var(--ink-of); font: inherit; text-decoration: none; cursor: pointer; transition: opacity var(--time-quick), scale var(--time-quick) var(--spring); }
.orbit__body b { font-size: var(--type-1); font-weight: var(--weight-name); }
.orbit__body.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, var(--fill-b) 1.5px 5px); box-shadow: 0 0 0 3px var(--fill-b), inset 0 0 0 1.5px var(--rest-lit); }
.orbit__body.is-quiet { opacity: 0.45; }
.orbit__body:is(:hover, :focus-visible) { z-index: 2; scale: 1.1; outline: 3px solid var(--now); outline-offset: 3px; }
/* What a finger finds is never smaller than a finger. */
.orbit__body::after { content: ''; position: absolute; inset: 50%; min-inline-size: 40px; min-block-size: 40px; translate: -50% -50%; }
.orbit__middle { position: absolute; display: grid; justify-items: center; translate: -50% -50%; text-align: center; line-height: var(--leading-tight); }
.orbit__says { display: grid; margin: 0; inline-size: max-content; max-inline-size: 230px; translate: -50% -100%; }
.orbit__side { grid-column: 1; align-self: center; min-width: 0; }
.orbit__side.is-end { grid-column: 3; }
.orbit__side h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
.orbit__side ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.orbit__side li { display: flex; align-items: center; gap: var(--space-2); }
.orbit__side li b { color: var(--text); font-weight: var(--weight-name); }
.orbit__side svg { flex: none; }
.orbit--slim { grid-template-columns: 1fr 1fr; gap: var(--space-4) var(--space-3); }
.orbit--slim .orbit__field { grid-column: 1 / -1; grid-row: 1; }
.orbit--slim .orbit__side { grid-column: auto; align-self: start; }
/* Behind the fold: every matter by its name, under the name of its group. */
.orbit__body.is-shown { pointer-events: none; }
.orbit__body.is-shown::after { content: none; }
.orbit__each { grid-column: 1 / -1; }
.orbit__named + .orbit__named { margin-block-start: var(--space-4); }
.orbit__named h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
.orbit__named ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.orbit__named li { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: baseline; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); }
.orbit__named li svg { translate: 0 1px; }
.orbit__named li b { font-weight: 500; }
.orbit__named li em { margin-inline-start: var(--space-2); font-style: normal; font-size: var(--type-0); color: var(--text-2); }
.orbit__named li small { display: block; font-size: var(--type-0); color: var(--text-3); }
.orbit__named li :is(b, small) { text-align: start; }
@media (prefers-reduced-motion: no-preference) { .orbit__body { animation: orbit-in var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } }
@keyframes orbit-in { from { opacity: 0; transform: scale(0.3); } }
</style>
