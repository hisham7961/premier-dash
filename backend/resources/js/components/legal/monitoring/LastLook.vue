<script setup>
/*
 * The last look at one subject, in the first window: each finding large, with its way to where it is seen to; beside it how far the
 * word of it went, from who was told to what is confirmed as delivered, a dot for each; and what the look could not see on amber.
 * A notice written, an attempt to deliver it and a delivery confirmed are three counts, because one is not proof of the next.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import Gripping from '../../layout/Gripping.vue';
import LookFacts from './LookFacts.vue';
import LookFindings from './LookFindings.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { gapLine, gapsOf } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ look: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const gaps = computed(() => gapsOf(props.look).map((gap) => gapLine(gap, { t, tn, locale: locale.value })));
const told = computed(() => ['people', 'notices', 'attempts', 'receipts'].map((key) => ({ key, label: t(`legal.monitoring.${key}`), count: props.look.told[key] })));
</script>

<template>
  <Gripping form="step" :wide="7">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.monitoring.whatItFound')" :period="isolateFigures(t('legal.monitoring.lastLook', { date: formatDate(look.started_at, locale) }))" :wide="12" :grips="grips">
        <LookFindings :look="look" big />
        <LookFacts class="facts" :look="look" />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile :hue="look.told.notices > 0 ? 'orchid' : null" :title="t('legal.monitoring.whoWasTold')" :wide="12" :grips="grips">
        <dl v-if="look.told.notices > 0" class="told">
          <div v-for="one in told" :key="one.key">
            <dt>{{ one.label }}</dt>
            <dd><b class="num">{{ formatNumber(one.count, { locale }) }}</b><DotCount v-if="one.count > 0" :count="one.count" :lines="2" /></dd>
          </div>
        </dl>
        <p v-else class="nobody">{{ t('legal.monitoring.nobodyTold') }}</p>
      </Tile>
    </template>
    <template v-if="gaps.length > 0" #default><Tile hue="amber" :title="t('legal.monitoring.whatItMissed')">
      <ul class="gaps"><li v-for="gap in gaps" :key="gap">{{ isolateFigures(gap) }}</li></ul>
    </Tile></template>
  </Gripping>
</template>

<style scoped>
.facts { margin-block-start: auto; padding-block-start: var(--space-6); }
.told { display: grid; gap: var(--space-4); margin: 0; font-size: var(--type-1); }
.told dd { display: grid; grid-template-columns: 3ch minmax(0, 1fr); align-items: center; gap: var(--space-3); margin: 0; }
.told b { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.nobody { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.gaps { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
