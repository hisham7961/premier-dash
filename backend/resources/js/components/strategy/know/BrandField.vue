<script setup>
/*
 * The brands side by side: as wide as what is sold under each, with a mark for every product in the hue of what the company is to it. A role no
 * document proves is hatched at the foot, and the brand of which nobody said a role has marks without a hue.
 *
 *     <BrandField :brands="[{ id, name, to, role, where, offers, offersSay, assetsSay, isProven, isUnsaid }]" :label />
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

const props = defineProps({ brands: { type: Array, required: true }, label: { type: String, required: true } });
const HUES = { owner: 'violet', own_label: 'violet', licensee: 'orchid', agent: 'teal', exclusive_distributor: 'teal', distributor: 'azure', reseller: 'sky' };
const MOST = 24;
const drawn = computed(() => [...props.brands].sort((one, other) => other.offers - one.offers).map((one) => ({ ...one, hue: HUES[one.role] ?? 'graphite', marks: Math.min(MOST, one.offers), over: Math.max(0, one.offers - MOST), grow: Math.max(2, Math.min(9, one.offers + 2)) })));
</script>

<template>
  <ul class="brands" :aria-label="label">
    <li v-for="one in drawn" :key="one.id" :class="`hue-${one.hue}`" :style="{ flexGrow: one.grow }">
      <RouterLink :to="one.to">
        <b :class="{ 'is-long': one.name.length > 28 }"><bdi>{{ one.name }}</bdi></b>
        <span class="brands__role">{{ one.role ? isolateFigures(one.where ? `${one.roleName}. ${one.where}` : one.roleName) : one.roleName }}</span>
        <span class="brands__marks" aria-hidden="true"><i v-for="n in one.marks" :key="n" /><em v-if="one.over > 0" class="num">+{{ one.over }}</em></span>
        <span class="brands__says">{{ isolateFigures(one.says) }}</span>
        <span v-if="one.role && !one.isProven" class="brands__bare" aria-hidden="true" />
      </RouterLink>
    </li>
  </ul>
</template>

<style scoped>
.brands { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: auto 0; padding: 0; list-style: none; }
.brands li { flex: 1 1 12rem; min-width: 0; }
.brands a { position: relative; display: flex; flex-direction: column; gap: var(--space-1); block-size: 100%; min-block-size: 158px; padding: var(--space-4); padding-block-end: var(--space-5); overflow: hidden; border-radius: var(--corner-inner); background: var(--ring-rest); color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.brands a:hover b, .brands a:focus-visible b { text-decoration: underline; }
.brands b { font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.brands b.is-long { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; font-size: var(--type-2); }
.brands__role { color: var(--text-2); }
.brands__marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); margin-block: auto var(--space-1); padding-block-start: var(--space-3); min-block-size: 16px; }
.brands__marks i { inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.brands__marks em { font-style: normal; color: var(--text-2); }
.brands__says { color: var(--text-3); }
.brands__bare { position: absolute; inset-inline: 0; inset-block-end: 0; block-size: 9px; background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); }
</style>
