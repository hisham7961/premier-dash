<script setup>
/* Each figure as it is and as it would be. Those that stay the same are left out, and those the reader may not see are counted. */
import { computed } from 'vue';
import ViewFigure from '../ViewFigure.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ compared: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key) => t(`enterprise.trust.${key}`);
const other = computed(() => props.compared.rows.filter(({ is_other: isOther }) => isOther));
</script>

<template>
  <p v-if="other.length === 0" class="quiet">{{ word('noOther') }}</p>
  <div v-else class="scrolls" tabindex="0" role="group" :aria-label="word('wouldChange')">
    <table>
      <thead><tr><th scope="col">{{ word('figure') }}</th><th scope="col" class="end">{{ word('before') }}</th><th scope="col" class="end">{{ word('after') }}</th></tr></thead>
      <tbody>
        <tr v-for="one in other" :key="one.figure"><th scope="row">{{ one.name[locale] ?? one.name.en }}</th><td class="end"><ViewFigure :metric="one.before" /></td><td class="end"><ViewFigure :metric="one.after" /></td></tr>
      </tbody>
    </table>
  </div>
  <p v-if="compared.left_out > 0" class="quiet">{{ tn('enterprise.trust.leftOut', compared.left_out) }}</p>
</template>

<style scoped>
.scrolls { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th, td { padding: 8px 0; text-align: start; border-bottom: 1px solid var(--border); font-weight: 500; }
thead th { font-size: 13px; color: var(--text-muted); }
.end { text-align: end; padding-inline-start: 16px; font-variant-numeric: tabular-nums; white-space: nowrap; }
.quiet { margin: 8px 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
</style>
