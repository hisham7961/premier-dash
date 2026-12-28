<script setup>
/*
 * What a policy says, and beside it what somebody proposes that it should say.
 *
 * Whoever agrees agrees to these words, so every one of them is here and the ones that would change
 * are marked in words as well as in colour. With one version there is one column.
 */
import { computed } from 'vue';
import { SITUATIONS } from '../../../lib/guardrails.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The version in force, or null. */
    now: { type: Object, default: null },
    /** The version that waits, or null. */
    proposed: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const { word } = useGuardrailWords();

const both = computed(() => props.now !== null && props.proposed !== null);

const says = (version) => (version === null ? {} : {
    title: inLocale(version, 'title', locale.value),
    does: version.ends_policy ? t('legal.guardrail.stopsApplying') : word('posture', version.posture),
    trigger: word('trigger', version.trigger),
    ...Object.fromEntries(Object.keys(SITUATIONS).map((column) => [column, word('behaviour', version[column])])),
    escalates: version.escalate_after_hours === null ? t('legal.guardrail.never') : tn('legal.guardrail.afterHours', version.escalate_after_hours),
    rationale: version.rationale,
});

const rows = computed(() => {
    const now = says(props.now);
    const next = says(props.proposed);
    // One that ends the policy says that and gives its reason; the rest would describe what is over.
    const lines = props.proposed?.ends_policy ? ['does', 'rationale'] : ['title', 'does', 'trigger', ...Object.keys(SITUATIONS), 'escalates', 'rationale'];

    return lines.map((key) => ({
        key,
        label: SITUATIONS[key] ? word('situation', SITUATIONS[key]) : t(`legal.guardrail.says.${key}`),
        now: now[key],
        next: next[key],
        changes: both.value && now[key] !== next[key],
    }));
});
</script>

<template>
  <table class="words" :class="{ 'words--both': both }">
    <thead v-if="both">
      <tr>
        <td />
        <th scope="col">{{ t('legal.guardrail.inForceNow') }}</th>
        <th scope="col">{{ t('legal.guardrail.proposedWords') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in rows" :key="row.key" :class="{ 'words__row--changes': row.changes }">
        <th scope="row">{{ row.label }}</th>
        <td v-if="now" :data-label="both ? t('legal.guardrail.inForceNow') : null"><bdi>{{ row.now }}</bdi></td>
        <td v-if="proposed" :data-label="both ? t('legal.guardrail.proposedWords') : null">
          <bdi>{{ row.next }}</bdi>
          <span v-if="row.changes" class="words__mark">{{ t('legal.guardrail.changes') }}</span>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped>
.words { width: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.words th, .words td { padding: var(--space-2) var(--space-3); text-align: start; vertical-align: top; border-block-end: 1px solid var(--border); }
.words tbody tr:last-child > * { border-block-end: 0; }
.words th { font-weight: 400; color: var(--text-muted); }
.words thead th { font-size: var(--type-1); font-weight: 500; }
.words tbody th { width: 34%; }
.words td { color: var(--text); overflow-wrap: anywhere; }
.words--both tbody th { width: 28%; }
.words__row--changes { background: var(--info-tint); }
.words__mark { display: block; font-size: var(--type-0); font-weight: 500; color: var(--info-text); }
@media (max-width: 640px) {
    .words thead { display: none; }
    .words, .words tbody, .words tr, .words th, .words td { display: block; }
    .words tbody th, .words--both tbody th { width: auto; padding-block-end: 0; border-block-end: 0; }
    .words td { padding-block-start: var(--space-1); }
    .words--both td:not(:last-child) { padding-block-end: 0; border-block-end: 0; }
    .words td[data-label]::before { content: attr(data-label); display: block; font-size: var(--type-0); color: var(--text-muted); }
}
</style>
