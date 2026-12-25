<script setup>
/* What happened with a request, from the asking to the last answer, a refused attempt with its reasons. */
import PageSection from '../../PageSection.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ steps: { type: Array, required: true } });

const { t, locale } = useI18n();
const KNOWN = ['requested', 'approved', 'rejected', 'withdrawn', 'superseded', 'consumed', 'refused', 'taken_back'];
const nameOf = (one) => t(`workforce.gov.steps.${KNOWN.includes(one.action) ? one.action : 'other'}`);
</script>

<template>
  <PageSection :title="t('workforce.gov.steps.title')">
    <ol class="steps">
      <li v-for="(one, at) in steps" :key="at">
        <strong>{{ nameOf(one) }}</strong>
        <span><bdi>{{ one.by ? asWritten(one.by.name) : t('workforce.gov.steps.platform') }}</bdi> <time :datetime="one.at"><bdi>{{ formatDateTime(one.at, locale) }}</bdi></time></span>
        <p v-if="one.note"><bdi>{{ one.note }}</bdi></p>
        <p v-for="why in one.because" :key="why.code">{{ sentenceOf(why, locale) }}</p>
      </li>
    </ol>
  </PageSection>
</template>

<style scoped>
.steps { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; font-size: 14px; line-height: 1.6; }
.steps li { display: grid; gap: 1px; padding-inline-start: 12px; border-inline-start: 2px solid var(--border); }
.steps span, .steps p { margin: 0; font-size: 13px; color: var(--text-muted); overflow-wrap: anywhere; }
.steps time { margin-inline-start: 6px; }
</style>
