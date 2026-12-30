<script setup>
/*
 * What one look came to, in a few lines.
 *
 * "Nothing found" is said only of a look that finished. What it could not see is said beside what it
 * found, because the two must never read alike.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { emptyHanded, findingLine, gapsOf, isOneSentence, isUnfinished, saidOfEach } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    look: { type: Object, default: null },
    /** The findings are listed in full elsewhere: only what kept the look from being whole. */
    brief: { type: Boolean, default: false },
    /** Each finding leads to where it is seen to. */
    linked: { type: Boolean, default: false },
    /** The page says of all that was found that it is new. */
    freshSaid: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, tn, locale: locale.value, freshSaid: props.freshSaid }));

const findings = computed(() => (props.brief ? [] : props.look?.findings ?? []));
const gaps = computed(() => (props.look === null ? 0 : gapsOf(props.look).length));
</script>

<template>
  <span v-if="look === null" class="result result--quiet">{{ t('legal.monitoring.notYet') }}</span>
  <span v-else class="result">
    <span v-if="isUnfinished(look)" class="result__stopped">{{ said(look.state, locale) }}</span>
    <span v-else-if="look.state.code === 'running'">{{ said(look.state, locale) }}</span>
    <template v-for="finding in findings" :key="finding.id">
      <component :is="linked && finding.link ? 'router-link' : 'span'" :to="linked && finding.link ? finding.link : undefined">{{ isolateFigures(findingLine(finding, words)) }}</component>
      <span v-for="one in saidOfEach(finding, locale)" :key="one" class="result--quiet">{{ isolateFigures(one) }}</span>
    </template>
    <span v-if="isOneSentence(look)" class="result--quiet">{{ isolateFigures(emptyHanded(look, words)) }}</span>
    <span v-if="look.findings_withheld > 0" class="result--quiet">{{ isolateFigures(tn('legal.monitoring.withheld', look.findings_withheld)) }}</span>
    <span v-if="gaps > 0" class="result__gap">{{ isolateFigures(tn('legal.monitoring.couldNotSee', gaps)) }}</span>
  </span>
</template>

<style scoped>
.result { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.result--quiet { color: var(--text-2); }
.result a { color: var(--text); text-underline-offset: 4px; }
.result__stopped { font-weight: 500; color: var(--danger-text); }
.result__gap { color: var(--warning-text); }
</style>
