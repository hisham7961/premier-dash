<script setup>
/*
 * The companies of a group, each a band as long as every other, filled as far as the group owns it. What belongs to other owners is the rest
 * of the band, hatched and named; the company at the head stands first and whole. A share nobody has stated (`null`) fills nothing and says
 * so; for a reader who may not know the shares (`undefined`) there are no bands.
 *
 *     <HeldCompanies :label="…" :items="[{ key, name, mark, share: '80', isHead, says: ['…'], out: false }]">
 *         <template #acts="{ item }">…</template>
 *         <template #under="{ item }">…</template>
 *     </HeldCompanies>
 */
import { computed } from 'vue';
import { decimalsOf, formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    /** Lower bands, beside something else that leads. */
    thin: Boolean,
});
const { t, locale } = useI18n();

const HUES = ['azure', 'violet', 'aqua', 'orchid', 'sky', 'petrol'];
/** From here on a band is wide enough for its words, on a phone as well. */
const ROOM = 60;
const percent = (share) => formatPercent(share, { locale: locale.value, decimals: decimalsOf(String(share), 0) });
const drawn = computed(() => {
    let n = 0;

    return props.items.map((item) => {
        const share = item.share === null || item.share === undefined ? item.share : Math.min(100, Math.max(0, Number(item.share)));

        return { ...item, share, hue: item.isHead ? 'head' : HUES[n++ % HUES.length], say: share == null ? null : percent(item.share), rest: share != null && share < 100 ? percent(String(100 - share)) : null };
    });
});
</script>

<template>
  <ul class="held" :class="{ 'held--thin': thin }" :aria-label="label">
    <li v-for="(item, n) in drawn" :key="item.key" :class="{ 'is-out': item.out }" :style="{ '--n': n }">
      <div class="held__head">
        <span class="held__name"><bdi>{{ item.name }}</bdi><small v-if="item.mark"><bdi>{{ item.mark }}</bdi></small></span>
        <span v-if="$slots.acts" class="held__acts"><slot name="acts" :item="item" /></span>
      </div>
      <div v-if="item.share !== undefined" class="held__band" :class="item.hue === 'head' ? 'held__band--head' : `hue-${item.hue}`" :style="item.hue === 'head' ? null : { '--on-hue': `var(--${item.hue}-on)`, '--band': `var(--${item.hue}-fill)` }">
        <!-- The words stand on the colour where it has room for them, and after it where it has none. -->
        <span v-if="item.share !== null && item.share < ROOM" class="held__ours held__ours--short" :style="{ inlineSize: `${item.share}%` }" aria-hidden="true" />
        <span class="held__say" :class="{ held__ours: item.share !== null && item.share >= ROOM }" :style="item.share !== null && item.share >= ROOM ? { inlineSize: `${item.share}%` } : null"><b v-if="item.say" class="num">{{ item.say }}</b><span>{{ item.isHead ? t('consolidation.overview.head') : item.say ? t('consolidation.held.ours') : t('consolidation.structure.notStated') }}</span></span>
        <span v-if="item.rest" class="held__rest"><b class="num">{{ item.rest }}</b> <span class="held__whose">{{ t('consolidation.report.word.theirs') }}</span></span>
      </div>
      <p v-if="item.says?.length || item.rest" class="held__says" :class="{ 'held__says--rest': !item.says?.length }"><span v-if="item.rest" class="held__theirs">{{ item.rest }} {{ t('consolidation.report.word.theirs') }}</span><span v-for="one in (item.says ?? []).filter(Boolean)" :key="one">{{ one }}</span></p>
      <slot name="under" :item="item" />
    </li>
  </ul>
</template>

<style scoped>
.held { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.held li { min-inline-size: 0; container-type: inline-size; }
.held__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); margin-block-end: var(--space-2); }
.held__name { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-inline-size: 0; font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.held__name small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.held__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.held__band { position: relative; display: flex; align-items: stretch; min-block-size: 64px; overflow: hidden; border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--hue, var(--text)) 34%, transparent) 0 2px, transparent 2px 9px), var(--ring-rest); }
.held--thin .held__band { min-block-size: 44px; }
.held__band--head .held__ours { background: var(--bone); }
.held__say { display: flex; flex-wrap: wrap; align-items: center; align-content: center; gap: 0 var(--space-2); padding: var(--space-2) var(--space-5); font-size: var(--type-1); color: var(--text); }
.held__ours { flex: none; background: var(--band, var(--hue)); }
.held__say.held__ours { color: var(--on-hue); }
.held__band--head .held__say.held__ours { color: var(--on-bone); }
.held__say b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.held__band:not(:has(.held__ours)) .held__say { color: var(--text-2); }
.held__rest { position: absolute; inset-block-start: 50%; inset-inline-end: var(--space-3); translate: 0 -50%; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--tile); color: var(--text-2); font-size: var(--type-1); white-space: nowrap; }
.held__says { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* Whose the rest is stands under a short band, so that nothing lies over the part that is ours. */
.held__theirs, .held__says--rest { display: none; }
@container (max-width: 480px) {
    .held__whose { display: none; }
    .held__says--rest { display: flex; }
    .held__theirs { display: inline; }
}
.is-out .held__ours { opacity: 0.35; }
@media (max-width: 640px) { .held__say { padding-inline: var(--space-4); } .held__rest { padding-inline: var(--space-2); } }
/* In a narrow window the share stands over its words, so that they end before the name of the other owners begins. */
@media (max-width: 640px) { .held__say.held__ours { flex-direction: column; flex-wrap: nowrap; align-items: flex-start; justify-content: center; } .held__say.held__ours b { line-height: var(--leading-tight); } }
@media (prefers-reduced-motion: no-preference) { .held__ours { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * 60ms) backwards; } }
</style>
