<script setup>
/* What waits for a second person, in the piece its page gives it: on lime for whoever may answer. Whoever asked cannot answer it themselves. */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ request: { type: Object, required: true } });
defineEmits(['approve', 'refuse']);
const { t, locale } = useI18n();
const about = computed(() => [sentenceOf(props.request.what.title, locale.value), props.request.about ? sentenceOf(props.request.about.title, locale.value) : null].filter(Boolean).join(': '));
</script>

<template>
  <div class="request" role="status">
    <p class="request__what">{{ about }}</p>
    <slot />
    <p v-if="request.why" class="request__why"><span><bdi><q>{{ request.why }}</q></bdi></span></p>
    <p>{{ t('enterprise.ties.askedBy', { name: request.by ?? t('enterprise.ties.somebody'), day: formatDate(request.at, locale) }) }}</p>
    <div v-if="request.may_answer" class="request__acts">
      <UiButton variant="primary" @click="$emit('approve', request)">{{ t('enterprise.ties.approve.act') }}</UiButton>
      <UiButton variant="secondary" @click="$emit('refuse', request)">{{ t('enterprise.ties.refuse.act') }}</UiButton>
    </div>
    <p v-else class="request__other">{{ t(request.is_mine ? 'enterprise.ties.askedYourself' : 'enterprise.ties.notYours') }}</p>
  </div>
</template>

<style scoped>
.request { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.request p { margin: 0; overflow-wrap: anywhere; }
.request .request__what { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.request .request__why { font-size: var(--type-2); }
.request__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.request__other { font-weight: var(--weight-name); }
</style>
