<script setup>
/*
 * The markets that are followed, a lane each, those of one standing under each other: a dot for each thing written down about it, a ring for
 * each gap found in it. All lanes count alike, so a market nobody knows anything of is seen as one. A name leads to its market.
 *
 *     <MarketLanes :groups="[{ key, name, rows: [{ id, to, name, about, facts, gaps, says }] }]" />
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ groups: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.list.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
/** So many marks stand in a lane before one of them is several, and then in every lane. */
const MOST = 18;
const each = computed(() => Math.max(1, Math.ceil(Math.max(0, ...props.groups.flatMap(({ rows }) => rows.map(({ facts, gaps }) => facts + gaps))) / MOST)));
const marks = (value) => (value > 0 ? Math.max(1, Math.round(value / each.value)) : 0);
const hasGaps = computed(() => props.groups.some(({ rows }) => rows.some(({ gaps }) => gaps > 0)));
</script>

<template>
  <div class="lanes">
    <section v-for="group in groups" :key="group.key">
      <h3>{{ group.name }}</h3>
      <FirstFew v-slot="{ rows: few }" :rows="group.rows" :most="8">
        <ul>
          <li v-for="one in few" :key="one.id" class="lane">
            <p class="lane__name"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName><small v-if="one.about">{{ isolateFigures(one.about) }}</small></p>
            <span v-if="one.facts + one.gaps > 0" class="lane__marks" aria-hidden="true"><i v-for="n in marks(one.facts)" :key="`f${n}`" /><i v-for="n in marks(one.gaps)" :key="`g${n}`" class="is-gap" /></span>
            <p class="lane__says" :class="{ 'lane__says--none': one.facts === 0 }">{{ isolateFigures(one.says) }}</p>
          </li>
        </ul>
      </FirstFew>
    </section>
    <p class="lanes__key"><span><i aria-hidden="true" />{{ word('facts') }}</span><span v-if="hasGaps"><i class="is-gap" aria-hidden="true" />{{ t('strategy.markets.pages.gaps') }}</span><span v-if="each > 1">{{ t('look.dot', { n: count(each) }) }}</span></p>
  </div>
</template>

<style scoped>
.lanes { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.lanes h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.lanes ul { margin: 0; padding: 0; list-style: none; }
.lane { display: grid; grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(0, max-content); align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); }
.lane p { margin: 0; min-width: 0; }
.lane__name { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-3); font-weight: 600; overflow-wrap: anywhere; }
.lane__name small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.lane__marks { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.lane .lane__says { grid-column: 3; font-size: var(--type-1); color: var(--text-2); }
.lane .lane__says--none { color: var(--text-3); }
.lanes i { flex: none; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: linear-gradient(var(--sky-lit), var(--sky-deep)); }
.lanes i.is-gap { background: none; box-shadow: inset 0 0 0 3px var(--amber-hue); }
.lanes__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-3); }
.lanes__key i { inline-size: 12px; block-size: 12px; }
.lanes__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
@media (max-width: 719px) {
  .lane { grid-template-columns: minmax(0, 1fr); }
  .lane .lane__says { grid-column: 1; }
}
</style>
