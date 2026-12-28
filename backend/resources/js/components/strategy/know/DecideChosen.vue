<script setup>
/* What can be said of the rows that are ticked, and of all rows of the page in one press. */
import { ref } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** From `useChosen`. */
    count: { type: Number, required: true },
    isAll: { type: Boolean, default: false },
    /** Whether what is chosen may be named in public searches once it is confirmed. */
    mayBePublic: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['all', 'confirm', 'refuse']);
const { t, tn, locale } = useI18n();
const isPublic = ref(false);
</script>

<template>
  <div class="chosen">
    <label class="chosen__tick"><input type="checkbox" :checked="isAll" @change="$emit('all', $event.target.checked)" /> <span>{{ t('strategy.know.decide.all') }}</span></label>
    <template v-if="count > 0">
      <span class="chosen__count">{{ isolateFigures(tn('strategy.know.decide.chosen', count, { n: formatNumber(count, { locale }) })) }}</span>
      <label v-if="mayBePublic" class="chosen__tick"><input v-model="isPublic" type="checkbox" /> <span>{{ t('strategy.know.decide.public') }}</span></label>
      <div class="chosen__acts">
        <UiButton size="sm" variant="primary" :loading="busy" @click="$emit('confirm', mayBePublic ? isPublic : undefined)">{{ t('strategy.know.decide.confirm') }}</UiButton>
        <UiButton size="sm" variant="danger-quiet" :disabled="busy" @click="$emit('refuse')">{{ t('strategy.know.decide.refuse') }}</UiButton>
      </div>
    </template>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.chosen { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); min-height: 44px; margin-block-end: var(--space-2); font-size: var(--type-1); color: var(--text); }
.chosen__tick { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; cursor: pointer; }
.chosen__tick input { width: 18px; height: 18px; accent-color: var(--brand-600); }
.chosen__count { color: var(--text-muted); }
.chosen__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
