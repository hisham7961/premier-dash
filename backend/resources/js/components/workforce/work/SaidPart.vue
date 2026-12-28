<script setup>
/* What was asked, answered and handed on, in the words of whoever said it, the latest last. */
import FirstFew from '../../FirstFew.vue';
import WhoLine from '../shared/WhoLine.vue';
import { askedIn } from '../../../lib/workforce/work.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ said: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (kind) => t(`workforce.work.said.${kind}`, {}, '') || t('workforce.work.said.other');
</script>

<template>
  <FirstFew v-slot="{ rows }" :rows="said" :most="8">
    <ol class="said">
      <li v-for="one in rows" :key="one.id">
        <p class="said__kind">{{ word(one.kind) }} <span>{{ isolateFigures(formatDateTime(one.at, locale)) }}</span></p>
        <p class="said__words" dir="auto">{{ one.kind === 'question' && one.by?.being === 'ai' ? askedIn(one.said, locale) : one.said }}</p>
        <p v-if="one.open" class="said__words" dir="auto"><strong>{{ word('open') }}:</strong> {{ one.open }}</p>
        <WhoLine v-if="one.by" :who="one.by" :size="28" />
      </li>
    </ol>
  </FirstFew>
</template>

<style scoped>
.said { list-style: none; margin: 0; padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.said li { display: grid; gap: var(--space-2); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.said li:last-child { border-block-end: 0; }
.said p { margin: 0; }
.said__kind { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.said__kind span { font-weight: 400; color: var(--text-muted); }
.said__words { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
</style>
