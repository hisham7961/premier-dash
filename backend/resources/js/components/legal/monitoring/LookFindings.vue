<script setup>
/* What a look found, a line each with its way to where it is seen to. One that did not finish found nothing that is known, and says so. */
import { computed } from 'vue';
import LookResult from './LookResult.vue';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { findingLine, isOneSentence, isUnfinished, saidOfEach } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ look: { type: Object, required: true }, big: { type: Boolean, default: false } });

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, tn, locale: locale.value }));
</script>

<template>
  <div :class="{ 'finds--big': big }">
    <p v-if="look.why" class="finds__stopped">{{ said(look.why, locale) }}</p>
    <ul v-if="look.findings.length > 0" class="finds">
      <li v-for="finding in look.findings" :key="finding.id">
        <component :is="finding.link ? 'router-link' : 'span'" :to="finding.link ?? undefined" class="finds__what">{{ isolateFigures(findingLine(finding, words)) }}</component>
        <span v-for="one in saidOfEach(finding, locale)" :key="one" class="finds__whose">{{ isolateFigures(one) }}</span>
        <span v-if="finding.company" class="finds__whose"><bdi>{{ finding.company.name }}</bdi></span>
      </li>
    </ul>
    <LookResult v-if="!isUnfinished(look) && (look.found === 0 || isOneSentence(look) || look.findings_withheld > 0)" class="finds__none" :look="{ ...look, left_out: [], not_looked: [] }" brief />
  </div>
</template>

<style scoped>
.finds { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.finds__what { font-weight: var(--weight-name); color: var(--text); }
a.finds__what { text-underline-offset: 4px; }
.finds__whose { display: block; color: var(--text-2); }
.finds__stopped { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.finds--big .finds { gap: var(--space-5); }
.finds--big :is(.finds__what, .finds__stopped) { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.finds--big .finds__none { font-size: var(--type-3); }
</style>
