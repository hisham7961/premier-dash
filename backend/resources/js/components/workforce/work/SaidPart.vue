<script setup>
/* What was asked, answered and handed on, in the words of whoever said it, the latest last: their face, what kind of word it was and when, and the words under it. */
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { askedIn } from '../../../lib/workforce/work.js';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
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
        <WhoFace v-if="one.by" :who="one.by" :size="36" />
        <p class="said__kind"><OpenableName v-if="one.by" :to="one.by.to ?? null"><bdi>{{ inLocale(one.by, 'name', locale) }}</bdi></OpenableName><b>{{ word(one.kind) }}</b><span>{{ isolateFigures(formatDateTime(one.at, locale)) }}</span></p>
        <p class="said__words" dir="auto">{{ one.kind === 'question' && one.by?.being === 'ai' ? askedIn(one.said, locale) : one.said }}</p>
        <p v-if="one.open" class="said__words" dir="auto"><strong>{{ word('open') }}:</strong> {{ one.open }}</p>
      </li>
    </ol>
  </FirstFew>
</template>

<style scoped>
.said { list-style: none; margin: 0; padding: 0; }
.said li { display: grid; grid-template-columns: 36px minmax(0, 1fr); gap: var(--space-1) var(--space-3); padding: var(--space-3) 0; }
.said li > * { grid-column: 2; }
.said li > :first-child:not(p) { grid-column: 1; grid-row: 1 / span 3; }
.said p { margin: 0; }
.said__kind { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.said__kind b { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.said__kind span { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.said__words { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
</style>
