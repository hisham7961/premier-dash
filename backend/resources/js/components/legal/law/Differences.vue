<script setup>
/* What a version says that the one before it did not, field by field: what it was, and what it is. */
import { isolateFigures } from '../../figureText.js';
import { beside } from '../../../lib/legalLaw.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ code, label, was: [], now: [] }]` */
    differs: { type: Array, required: true },
});

const { t, locale } = useI18n();
/** Each cell begins with what it says, so it begins as a line does. */
const atStart = (line) => line.charAt(0).toUpperCase() + line.slice(1);
</script>

<template>
  <dl class="differs">
    <div v-for="one in differs" :key="one.code" class="differs__row">
      <dt>{{ said(one.label, locale) }}</dt>
      <dd>
        <span class="differs__was"><span class="sr-only">{{ t('legal.law.was') }}</span> {{ isolateFigures(beside(one.was, locale) || atStart(t('legal.law.saidNothing'))) }}</span>
        <span class="differs__now"><span class="sr-only">{{ t('legal.law.becomes') }}</span> {{ isolateFigures(beside(one.now, locale) || atStart(t('legal.law.saysNothing'))) }}</span>
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.differs { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.differs__row { display: grid; gap: 0 var(--space-3); }
.differs dt { color: var(--text-muted); }
.differs dd { display: grid; margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.differs__was { color: var(--text-muted); text-decoration: line-through; text-decoration-color: var(--border-strong); }
.differs__now { font-weight: 500; }
@media (min-width: 480px) {
    .differs__row { grid-template-columns: minmax(0, 1fr) minmax(0, 3fr); }
}
</style>
