<script setup>
/*
 * The way a version takes to force: every step, who did it and when, and what the next one asks.
 *
 * The button for the next step stands beside it, and only for somebody whose step it is. Everybody
 * else is told what it waits for and whose it is.
 */
import { computed } from 'vue';
import RefusalNote from '../RefusalNote.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { said } from '../../../lib/legalDuty.js';
import { stepRows } from '../../../lib/legalLaw.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    path: { type: Object, required: true },
    /** What does each step: `{ [step]: { label, to } }`, or `{ label }` for one the page carries out. */
    acts: { type: Object, default: () => ({}) },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const auth = useAuthStore();

const next = computed(() => props.path.next);
const mine = computed(() => next.value !== null && auth.can(next.value.permission));
const act = computed(() => (mine.value ? props.acts[next.value.step] ?? null : null));

const rows = computed(() => stepRows(props.path, { t, locale: locale.value }).map((row) => (row.key === next.value?.step
    ? { ...row, about: [said(next.value, locale.value), !mine.value && t(`legal.law.whose.${next.value.permission.split('.')[1]}`)].filter(Boolean) }
    : row)));
</script>

<template>
  <RowList :rows="rows">
    <template #acts="{ row }">
      <template v-if="row.key === next?.step && act">
        <OpenableLink v-if="act.to" :to="act.to" class="go">{{ act.label }}</OpenableLink>
        <UiButton v-else size="sm" variant="primary" :loading="busy" @click="$emit('act', row.key)">{{ act.label }}</UiButton>
      </template>
    </template>
  </RowList>
  <RefusalNote :reasons="refusals" />
</template>

<style scoped>
.go { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
