<script setup>
/*
 * Who was asked to approve our letter, what they decided, and whether that still covers it.
 *
 * An approval holds for exact words and exact enclosures. Changing either leaves it standing for
 * something else, and the page says so instead of showing "approved".
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['read']);

const { t, locale } = useI18n();
const when = (value) => formatDateTime(value, locale.value);

const approval = computed(() => props.letter.approval);
const TONES = { pending: 'info', approved: 'positive', rejected: 'danger', withdrawn: 'neutral', superseded: 'neutral' };
const KEYS = { pending: 'waiting', approved: 'approved', rejected: 'refused', withdrawn: 'withdrawn', superseded: 'superseded' };

const said = computed(() => {
    const { status, requested_by: asker, requested_at: asked, decided_by: decider, decided_at: decided } = approval.value;

    return t(`legal.letter.approval.${KEYS[status]}`, status === 'pending' ? { who: named(asker), when: when(asked) } : { who: named(decider), when: when(decided) });
});

/** What is true of an approval that was given: used, run out, or good until a moment. */
const standing = computed(() => {
    const { status, consumed_at: used, has_lapsed: lapsed, expires_at: until } = approval.value;
    if (status !== 'approved') return null;
    if (used) return t('legal.letter.approval.spent', { when: when(used) });
    if (lapsed) return t('legal.letter.approval.lapsed', { when: when(until) });

    return until ? t('legal.letter.approval.until', { when: when(until) }) : null;
});
/** One that was used covered the letter as it left. Only one still to be used can stop covering it. */
const strayed = computed(() => ['pending', 'approved'].includes(approval.value.status) && !approval.value.consumed_at && !approval.value.covers_this_letter);
const notes = computed(() => (props.letter.masked ? [] : [
    approval.value.request_note && { key: 'asked', label: t('legal.letter.approval.note1'), words: approval.value.request_note },
    approval.value.decision_note && { key: 'decided', label: t('legal.letter.approval.said'), words: approval.value.decision_note },
].filter(Boolean)));
</script>

<template>
  <PageSection :title="t('legal.letter.approval.title')">
    <template #actions>
      <UiButton v-if="approval" size="sm" variant="ghost" @click="emit('read')">{{ t('legal.letter.approval.read') }}</UiButton>
    </template>

    <p v-if="!approval" class="line">{{ t('legal.letter.approval.none') }}</p>
    <div v-else class="stack">
      <div class="head">
        <StatusChip :tone="strayed ? 'warning' : TONES[approval.status]" :label="t(`legal.approval.state.${approval.status}`)" />
        <p class="line">{{ isolateFigures(said) }}</p>
      </div>
      <p v-if="strayed" class="line line--open">{{ t('legal.letter.approval.changed') }}</p>
      <p v-else-if="standing" class="line">{{ isolateFigures(standing) }}</p>
      <p v-for="note in notes" :key="note.key" class="line">{{ note.label }}: <bdi>{{ note.words }}</bdi></p>
    </div>
  </PageSection>
</template>

<style scoped>
.stack { display: grid; gap: var(--space-1); }
.head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.line--open { color: var(--warning-text); }
</style>
