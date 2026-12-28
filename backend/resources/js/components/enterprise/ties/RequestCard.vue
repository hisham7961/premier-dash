<script setup>
/* What waits for a second person. Whoever asked cannot answer it themselves. */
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
    <div class="request__what">
      <strong>{{ about }}</strong>
      <span>{{ t('enterprise.ties.askedBy', { name: request.by ?? t('enterprise.ties.somebody'), day: formatDate(request.at, locale) }) }}</span>
      <bdi v-if="request.why">{{ request.why }}</bdi>
      <slot />
    </div>
    <template v-if="request.may_answer">
      <UiButton size="sm" @click="$emit('approve', request)">{{ t('enterprise.ties.approve.act') }}</UiButton>
      <UiButton size="sm" variant="secondary" @click="$emit('refuse', request)">{{ t('enterprise.ties.refuse.act') }}</UiButton>
    </template>
    <span v-else class="request__quiet">{{ t(request.is_mine ? 'enterprise.ties.waitsForOther' : 'enterprise.ties.notYours') }}</span>
  </div>
</template>

<style scoped>
.request { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-4); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--border-strong); border-radius: var(--radius-lg); }
.request__what { flex: 1 1 260px; display: grid; gap: var(--space-1); min-width: 0; line-height: var(--leading-body); }
.request__what span, .request__quiet { font-size: var(--type-1); color: var(--text-muted); }
</style>
