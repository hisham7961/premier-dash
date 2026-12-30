<script setup>
/* What people did about an operation since it met the guardrails: who was asked, who let it through and until when. */
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WorkOn from '../work/WorkOn.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    decision: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    /** What is said to whoever cannot answer it, a line each. */
    notes: { type: Array, default: () => [] },
    mayAsk: { type: Boolean, default: false },
    asking: { type: Boolean, default: false },
    mayTakeBack: { type: Boolean, default: false },
});
const emit = defineEmits(['ask', 'takeBack', 'changed']);

const { t, locale } = useI18n();
const { word } = useGuardrailWords();
const at = (moment) => formatDateTime(moment, locale.value);

const standingOf = (release) => {
    if (release.revoked_at) return { tone: 'neutral', label: t('legal.guardrail.takenBack') };

    return release.standing ? { tone: 'positive', label: t('legal.guardrail.stillLasts') } : { tone: 'neutral', label: t('legal.guardrail.ranOut') };
};
</script>

<template>
  <Tile :title="t('legal.guardrail.becameOf')" :grips="grips">
    <p v-if="decision.approvals.length === 0 && decision.releases.length === 0" class="none">{{ t('legal.guardrail.nothingSince') }}</p>
    <ul v-else class="events">
      <li v-for="asked in decision.approvals" :key="`approval-${asked.id}`">
        <p class="events__what">{{ t('legal.guardrail.releaseOnce') }}<StatusChip :tone="{ pending: 'info', approved: 'positive', rejected: 'danger' }[asked.status] ?? 'neutral'" :label="t(`legal.approval.state.${asked.status}`)" /></p>
        <p v-if="asked.decided_by"><bdi>{{ asked.decided_by.name }}</bdi></p>
        <p>{{ isolateFigures(at(asked.decided_at ?? asked.asked_at)) }}</p>
      </li>
      <li v-for="release in decision.releases" :key="`release-${release.id}`">
        <p class="events__what">{{ word('release_kind', release.kind) }}<StatusChip v-bind="standingOf(release)" /></p>
        <p v-if="release.basis">{{ word('basis', release.basis) }}</p>
        <p class="events__said"><bdi>{{ release.reason }}</bdi></p>
        <p>{{ isolateFigures(t(release.granted_to ? 'legal.guardrail.givenTo' : 'legal.guardrail.givenToAll', { by: asWritten(release.granted_by?.name), to: asWritten(release.granted_to?.name), at: at(release.granted_at), until: at(release.expires_at) })) }}</p>
        <p v-if="release.revoked_at">{{ isolateFigures(t('legal.guardrail.takenBackBy', { by: asWritten(release.revoked_by?.name), at: at(release.revoked_at) })) }} <bdi>{{ release.revoked_reason }}</bdi></p>
        <UiButton v-if="release.standing && mayTakeBack" size="sm" variant="secondary" @click="emit('takeBack', release)">{{ t('legal.guardrail.takeBack') }}</UiButton>
      </li>
    </ul>
    <WorkOn v-if="decision.work.length > 0" class="asked" :work="decision.work" @changed="emit('changed')" />
    <div v-if="notes.length > 0 || mayAsk" class="next">
      <p v-for="note in notes" :key="note">{{ isolateFigures(note) }}</p>
      <UiButton v-if="mayAsk" size="sm" variant="secondary" :loading="asking" @click="emit('ask')">{{ t('legal.guardrail.askMore') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.none, .events p, .next p { margin: 0; overflow-wrap: anywhere; }
.none, .events, .next { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.events { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.events li { display: grid; justify-items: start; gap: var(--space-1); }
.events .events__what { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.events .events__said { color: var(--text); }
.next { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.asked { margin-block-start: var(--space-4); }
</style>
