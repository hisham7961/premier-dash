<script setup>
/* What the guardians found here and is open. Each leads to its own incident, where it is taken, put off or closed. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import ViewFigure from '../ViewFigure.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { GRAVE, chipOf } from '../../../lib/enterprise/tones.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const rest = computed(() => Math.max(0, props.block.all - props.block.found.length));
</script>

<template>
  <NothingYet v-if="block.found.length === 0" :text="t('enterprise.ground.nothingFound')" />
  <div v-else class="found">
    <ul class="found__all">
      <li v-for="one in block.found" :key="one.id" class="one">
        <p class="one__title"><OpenableName :to="one.link">{{ isolateFigures(sentenceOf(one.title, locale)) }}</OpenableName></p>
        <p class="one__about">
          <StatusChip :tone="chipOf(GRAVE[one.severity])" :label="t(`legal.risk.severity.${one.severity}`)" />
          <span>{{ t(`strategy.guard.incidents.states.${one.state}`, {}, '') }}</span>
          <span class="figures">{{ t('enterprise.ground.since', { day: formatDate(one.since, locale) }) }}</span>
        </p>
        <span v-if="one.value" class="one__value figure-column"><ViewFigure :metric="one.value" /></span>
      </li>
    </ul>
    <p v-if="rest > 0" class="found__rest">{{ isolateFigures(tn('enterprise.ground.moreFound', rest, { n: formatNumber(rest, { locale }) })) }}</p>
  </div>
</template>

<style scoped>
.found { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.found__all { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.one { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.one + .one { border-block-start: 1px solid var(--border); }
.one__title { margin: 0; font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.one__about { grid-column: 1; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.one__value { grid-column: 2; grid-row: 1; font-weight: 500; color: var(--text); text-align: var(--side-of-figures); }
.found__rest { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text-muted); background: var(--surface-sunken); border-block-start: 1px solid var(--border); }
</style>
