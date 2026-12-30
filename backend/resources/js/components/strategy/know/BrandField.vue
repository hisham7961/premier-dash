<script setup>
/*
 * The brands side by side: as wide as what is sold under each, with a mark for every product in the hue of what the company is to it. A role no
 * document proves is hatched at the foot, which the key says once, and the brand of which nobody said a role has marks without a hue. A brand nothing is sold under has
 * nothing to draw: it is a line under the field, with its role and its way. One that waits for a word is always drawn, for it is ticked here.
 *
 *     <BrandField :brands="[{ id, name, to, role, roleName, offers, says, isUnproven, state, isWaiting }]" :label :unproven><template #tick="{ brand }">…</template></BrandField>
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import StatusChip from '../../StatusChip.vue';
import { RouterLink } from 'vue-router';

const props = defineProps({ brands: { type: Array, required: true }, label: { type: String, required: true }, unproven: { type: String, required: true } });
const HUES = { owner: 'violet', own_label: 'violet', licensee: 'orchid', agent: 'teal', exclusive_distributor: 'teal', distributor: 'azure', reseller: 'sky' };
const MOST = 24;
const all = computed(() => [...props.brands].sort((one, other) => other.offers - one.offers).map((one) => ({ ...one, hue: HUES[one.role] ?? 'graphite', marks: Math.min(MOST, one.offers), over: Math.max(0, one.offers - MOST), grow: Math.max(2, Math.min(9, one.offers + 2)) })));
const drawn = computed(() => all.value.filter((one) => one.offers > 0 || one.isWaiting));
const bare = computed(() => all.value.filter((one) => !(one.offers > 0 || one.isWaiting)));
</script>

<template>
  <ul v-if="drawn.length > 0" class="brands" :aria-label="label">
    <li v-for="one in drawn" :key="one.id" :class="`hue-${one.hue}`" :style="{ flexGrow: one.grow }">
      <RouterLink :to="one.to">
        <b :class="{ 'is-long': one.name.length > 28 }"><bdi>{{ one.name }}</bdi></b>
        <span class="brands__role">{{ isolateFigures(one.roleName) }}</span>
        <span class="brands__marks" aria-hidden="true"><i v-for="n in one.marks" :key="n" /><em v-if="one.over > 0" class="num">+{{ one.over }}</em></span>
        <span class="brands__says">{{ isolateFigures(one.says) }}</span>
      </RouterLink>
      <div v-if="one.isWaiting || one.state" class="brands__state"><slot v-if="one.isWaiting" name="tick" :brand="one" /><StatusChip v-if="one.state" :tone="one.state.tone" :label="one.state.state" /></div>
      <span v-if="one.isUnproven" class="brands__bare" aria-hidden="true" />
    </li>
  </ul>
  <p v-if="all.some(({ isUnproven }) => isUnproven)" class="brands__key"><i class="brands__hatch" aria-hidden="true" />{{ unproven }}</p>
  <ul v-if="bare.length > 0" class="brands__none">
    <li v-for="one in bare" :key="one.id"><i v-if="one.isUnproven" class="brands__hatch" aria-hidden="true" /><RouterLink :to="one.to"><bdi>{{ one.name }}</bdi></RouterLink><span>{{ isolateFigures(one.roleName) }}</span><span>{{ isolateFigures(one.says) }}</span><StatusChip v-if="one.state" :tone="one.state.tone" :label="one.state.state" /></li>
  </ul>
</template>

<style scoped>
.brands { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: auto 0; padding: 0; list-style: none; }
.brands li { position: relative; display: flex; flex-direction: column; flex: 1 1 12rem; min-width: 0; padding-block-end: var(--space-2); overflow: hidden; border-radius: var(--corner-inner); background: var(--ring-rest); }
.brands a { display: flex; flex: 1; flex-direction: column; gap: var(--space-1); min-block-size: 146px; padding: var(--space-4); padding-block-end: var(--space-3); border-radius: var(--corner-inner); color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.brands a:hover b, .brands a:focus-visible b { text-decoration: underline; }
.brands b { font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.brands b.is-long { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; font-size: var(--type-2); }
.brands__role { color: var(--text-2); }
.brands__marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); margin-block: auto var(--space-1); padding-block-start: var(--space-3); min-block-size: 16px; }
.brands__marks i { inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.brands__marks em { font-style: normal; color: var(--text-2); }
.brands__says { color: var(--text-3); }
.brands__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: 0 var(--space-4) var(--space-3); }
.brands__key { display: flex; align-items: center; gap: var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.brands__hatch { flex: none; align-self: center; inline-size: 18px; block-size: 9px; background: repeating-linear-gradient(135deg, var(--text-2) 0 2px, transparent 2px 7px); }
.brands__none { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-6); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.brands__none li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); min-width: 0; }
.brands__none li:has(> .brands__hatch) { position: relative; padding-inline-start: calc(18px + var(--space-2)); }
.brands__none .brands__hatch { position: absolute; inset-inline-start: 0; inset-block-start: calc((1lh - 9px) / 2); }
.brands__none a { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.brands__none a:hover, .brands__none a:focus-visible { text-decoration: underline; }
.brands__bare { position: absolute; inset-inline: 0; inset-block-end: 0; block-size: 9px; background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); }
@media (max-width: 599px) { .brands a { min-block-size: 0; } .brands__marks { margin-block-start: 0; } }
</style>
