<script setup>
/* What one version of a procedure says: its words or its paper, and its steps. */
import OpenableLink from '../../legal/OpenableLink.vue';
import StepsOf from './StepsOf.vue';
import { directionOf } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ version: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
</script>

<template>
  <div class="says">
    <p v-if="version.forgotten_on" class="quiet">{{ word('forgotten', { day: formatDate(version.forgotten_on, locale) }) }}</p>
    <p v-if="version.summary" class="summary"><bdi>{{ version.summary }}</bdi></p>
    <p v-if="version.paper" class="quiet"><template v-if="version.paper.title === null">{{ word('paperClosed') }}</template><OpenableLink v-else :to="version.paper.link"><bdi>{{ version.paper.title }}</bdi></OpenableLink> <template v-if="version.paper_has_words === false">{{ word('paperUnread') }}</template></p>
    <p v-if="version.paper_says_otherwise" class="quiet">{{ word('paperReadAnew') }}</p>
    <StepsOf v-if="version.steps.length > 0" :steps="version.steps" />
    <p v-if="version.text" class="text" :dir="directionOf(version.text, locale)">{{ version.text }}</p>
  </div>
</template>

<style scoped>
.says { display: grid; gap: var(--space-3); }
.says p { margin: 0; }
.summary { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); }
.text { max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-wrap; overflow-wrap: anywhere; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
</style>
