<script setup>
/*
 * One look: what it found and where to read it, what it could not see, and who was told.
 *
 * A notice written, an attempt to deliver it and a delivery confirmed are three counts, because one
 * of them is not proof of the next.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import LookFacts from './LookFacts.vue';
import LookFindings from './LookFindings.vue';
import { isolateFigures } from '../../figureText.js';
import { counted } from '../../../lib/legalDuty.js';
import { gapLine, gapsOf } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ look: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const gaps = computed(() => gapsOf(props.look).map((gap) => gapLine(gap, { t, tn, locale: locale.value })));
const told = computed(() => ['people', 'notices', 'attempts', 'receipts']
    .map((key) => ({ key, label: t(`legal.monitoring.${key}`), metric: counted(props.look.told[key]), kind: 'count' })));
</script>

<template>
  <div class="look">
    <section>
      <h3>{{ t('legal.monitoring.whatItFound') }}</h3>
      <LookFindings :look="look" />
    </section>

    <section v-if="gaps.length > 0">
      <h3>{{ t('legal.monitoring.whatItMissed') }}</h3>
      <ul class="look__list"><li v-for="gap in gaps" :key="gap">{{ isolateFigures(gap) }}</li></ul>
    </section>

    <section>
      <h3>{{ t('legal.monitoring.whoWasTold') }}</h3>
      <FigureStrip v-if="look.told.notices > 0" :figures="told" />
      <p v-else class="look__quiet">{{ t('legal.monitoring.nobodyTold') }}</p>
    </section>

    <LookFacts :look="look" />
  </div>
</template>

<style scoped>
.look { display: grid; gap: var(--space-4); }
.look h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text-2); }
.look__list { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.look__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
