<script setup>
/*
 * What the last run said of one check beside what it found: how much it looked at, what of that it
 * did not judge, or why it could not look. An empty list above is read by this.
 */
import { computed } from 'vue';
import LeftOut from './LeftOut.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage, stretchLabel } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Null where no run has asked it. */
    said: { type: Object, default: null },
});

const { t, locale } = useI18n();

const when = computed(() => props.said && isolateFigures(t('legal.audit.check.lastOver', {
    when: formatDate(props.said.finished_at, locale.value),
    days: stretchLabel(props.said, locale.value),
})));

const words = computed(() => {
    if (props.said === null) return t('legal.audit.check.never');
    if (props.said.reason) return inLanguage(locale.value, props.said.reason, props.said.reason_ar);
    if (props.said.examined === null) return null;

    return `${t('legal.audit.examined', { n: formatNumber(props.said.examined, { locale: locale.value }) })}.`;
});
</script>

<template>
  <Tile :title="t('legal.audit.check.last')">
    <div class="last">
      <p v-if="when" class="last__when">{{ when }}</p>
      <p v-if="words">{{ isolateFigures(words) }}</p>
      <LeftOut v-if="said?.unjudged?.length > 0" :title="t('legal.audit.check.leftOut')" :notes="said.unjudged" />
    </div>
  </Tile>
</template>

<style scoped>
.last { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.last p { margin: 0; max-width: 76ch; }
.last .last__when { font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
