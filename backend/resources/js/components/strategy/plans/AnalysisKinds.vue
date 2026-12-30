<script setup>
/* The seven kinds as the shapes they are drawn in, each with the question it answers. For whoever may write, a press on one begins an analysis of that kind. */
import KindShape from '../../marks/KindShape.vue';
import Tile from '../../layout/Tile.vue';
import { KINDS } from '../../../lib/strategy/plans.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `(kind) => void`; null where nothing may be begun here. */
    begin: { type: Function, default: null },
    /** `lead` where no list stands above it. */
    rank: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const name = (kind) => t(`strategy.plans.kinds.${kind}.short`);
</script>

<template>
  <Tile :title="t('strategy.plans.studies.which')" :rank="rank" :wide="12" :grips="grips">
    <ul class="shapes">
      <li v-for="kind in KINDS" :key="kind">
        <component :is="begin ? 'button' : 'div'" v-bind="begin ? { type: 'button', 'aria-label': `${t('strategy.plans.studies.begin')}: ${name(kind)}`, onClick: () => begin(kind) } : {}" class="shapes__one">
          <KindShape :kind="kind" />
          <strong>{{ name(kind) }}</strong>
          <span>{{ t(`strategy.plans.kinds.${kind}.for`) }}</span>
        </component>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.shapes { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: var(--space-5) var(--space-4); margin: 0; padding: 0; list-style: none; }
.shapes__one { --shape: 72px; --mark: var(--teal-hue); display: grid; align-content: start; gap: var(--space-1); inline-size: 100%; block-size: 100%; padding: var(--space-3); border: 0; border-radius: var(--corner-inner, var(--space-5)); background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; color: var(--text-2); }
.shapes__one strong { margin-block-start: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
button.shapes__one { cursor: pointer; }
button.shapes__one:hover { background: var(--control); }
@media (max-width: 899px) {
    .shapes { grid-template-columns: minmax(0, 1fr); gap: var(--space-1); }
    .shapes__one { --shape: 48px; grid-template-columns: auto minmax(0, 1fr); column-gap: var(--space-4); padding-inline: 0; }
    .shapes__one svg { grid-row: 1 / span 2; }
    .shapes__one strong { margin-block-start: 0; }
}
</style>
