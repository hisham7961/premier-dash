<script setup>
/*
 * Before what somebody wrote is lost: what it is, and the two ways on. To keep writing is the main one, and every way
 * that nobody may have meant, a key or a press beside it, is that one too.
 */
import { computed } from 'vue';
import UiButton from './UiButton.vue';
import UiModal from './UiModal.vue';
import { asWritten } from '../lib/bilingual.js';
import { isolateFigures } from './figureText.js';
import { leaving } from '../lib/leaving.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const lost = computed(() => (leaving.value?.from ? t('app.leaving.lostIn', { name: asWritten(leaving.value.from) }) : t('app.leaving.lost')));
</script>

<template>
  <UiModal v-if="leaving" open above lightly size="sm" :title="t('app.leaving.title')" @close="leaving.answer(false)">
    <p class="lost">{{ isolateFigures(lost) }}</p>
    <template #footer>
      <UiButton variant="secondary" @click="leaving.answer(true)">{{ t('app.leaving.go') }}</UiButton>
      <UiButton variant="primary" @click="leaving.answer(false)">{{ t('app.leaving.stay') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.lost { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
</style>
