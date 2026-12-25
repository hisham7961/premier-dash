<script setup>
/* How a result stands: the checks it passed and did not pass, who decided about it, and what they said. */
import { computed } from 'vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StatusChip from '../../StatusChip.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
/** What did not pass is read first. */
const checks = computed(() => [...props.result.checks].sort((one, other) => Number(one.passed) - Number(other.passed)));
</script>

<template>
  <div class="checks">
    <p v-if="checks.length === 0" class="checks__note">{{ word('noChecks') }}</p>
    <ul v-else>
      <li v-for="one in checks" :key="one.key">
        <StatusChip :tone="one.passed ? 'positive' : 'danger'" :label="word(one.passed ? 'checkPassed' : 'checkFailed')" />
        <span v-if="inLocale(one, 'name', locale)">{{ inLocale(one, 'name', locale) }}</span>
        <span v-if="one.why" class="checks__why">{{ isolateFigures(inLocale(one.why, 'text', locale)) }}</span>
      </li>
    </ul>
    <p v-if="result.checked_at" class="checks__note">{{ isolateFigures(word('checked', { when: formatDateTime(result.checked_at, locale) })) }}</p>
    <template v-if="result.settled_by || result.note">
      <WhoLine v-if="result.settled_by" :who="result.settled_by" :size="32" />
      <p v-if="result.note" class="checks__said" dir="auto">{{ result.note }}</p>
      <SinceWhen v-if="result.settled_at" :on="result.settled_at" />
    </template>
  </div>
</template>

<style scoped>
.checks { display: grid; gap: 12px; padding: 16px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.checks ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.checks li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; font-size: 14px; line-height: 1.6; color: var(--text); }
.checks__why { flex-basis: 100%; font-size: 13px; color: var(--text-muted); }
.checks__note { margin: 0; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.checks__said { margin: 0; font-size: 14px; line-height: 1.7; white-space: pre-line; overflow-wrap: anywhere; color: var(--text); }
</style>
