<script setup>
/* What can be asked for: every way of working with what it answers, what it has to know, its parts and what it ends in. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The rows of `GET playbooks`. */
    ways: { type: Array, required: true },
    may: { type: Boolean, default: false },
});
defineEmits(['use']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.chief.ask.${key}`);
const own = (one, key) => inLocale(one, key, locale.value);
/** Those that do not fit what the companies do come last. */
const rows = computed(() => [...props.ways].sort((one, other) => (one.fits === false) - (other.fits === false)));
const needs = (one) => one.takes.filter(({ needed }) => needed).map(({ key }) => t(`workforce.chief.understood.takes.${key}`));
</script>

<template>
  <ul class="ways">
    <li v-for="one in rows" :key="one.key">
      <FoldedPart :label="own(one, 'name')" :says="one.fits === false ? word('doesNotFit') : own(one, 'purpose')">
        <div class="ways__in">
          <p v-if="one.fits === false">{{ own(one, 'purpose') }}</p>
          <p><strong>{{ word('endsIn') }}</strong> {{ own(one, 'result') }}</p>
          <p><strong>{{ t('workforce.chief.understood.decides') }}</strong> {{ own(one.decides, 'text') }}</p>
          <p v-if="needs(one).length > 0"><strong>{{ word('takes') }}</strong> {{ formatList(needs(one), locale) }}</p>
          <p><strong>{{ isolateFigures(tn('workforce.chief.plan.parts', one.steps.length)) }}</strong> {{ formatList(one.steps.map((step) => asWritten(own(step, 'title'))), locale) }}</p>
          <UiButton v-if="may" size="sm" @click="$emit('use', one)">{{ word('use') }}</UiButton>
        </div>
      </FoldedPart>
    </li>
  </ul>
</template>

<style scoped>
.ways { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-items: start; margin: 0; padding: 0; list-style: none; }
.ways__in { display: grid; justify-items: start; gap: var(--space-2); }
.ways p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.ways strong { display: block; font-weight: 500; color: var(--text); }
@media (min-width: 1000px) { .ways { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
