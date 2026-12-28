<script setup>
/* Said wherever one speaks with an employee: what is heard of the reader, and that the platform has no voice to answer with. */
import { canSpeak } from '../../../lib/voice.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** Whether a question can be dictated here. */
    listens: { type: Boolean, default: false },
    /** Whether answers stand here that the device can read out. */
    reads: { type: Boolean, default: false },
});

const { t } = useI18n();
const word = (key) => t(`workforce.talk.heard.${key}`);
</script>

<template>
  <p class="heard">{{ word(listens ? 'dictated' : 'typed') }} {{ word(reads && canSpeak() ? 'readOut' : 'silent') }}</p>
</template>

<style scoped>
.heard { max-width: 72ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
