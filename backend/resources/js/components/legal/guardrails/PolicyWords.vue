<script setup>
/*
 * What a policy says, and beside it what somebody proposes that it should say.
 *
 * Whoever agrees agrees to these words, so every one of them is here and the ones that would change
 * are marked in words as well as in colour. With one version they are facts beside each other.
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
  <dl v-if="!both" class="only">
    <div v-for="row in rows" :key="row.key" :class="{ 'is-long': row.key === 'rationale' }"><dt>{{ row.label }}</dt><dd><bdi>{{ row.now ?? row.next }}</bdi></dd></div>
  </dl>
  <table v-else class="words">
    <thead>
      <tr>
        <td />
        <th scope="col">{{ t('legal.guardrail.inForceNow') }}</th>
        <th scope="col">{{ t('legal.guardrail.proposedWords') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in rows" :key="row.key" :class="{ 'words__row--changes': row.changes }">
        <th scope="row">{{ row.label }}</th>
        <td :data-label="t('legal.guardrail.inForceNow')"><bdi>{{ row.now }}</bdi></td>
        <td :data-label="t('legal.guardrail.proposedWords')">
          <bdi>{{ row.next }}</bdi>
          <span v-if="row.changes" class="words__mark">{{ t('legal.guardrail.changes') }}</span>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped>
.only { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.only .is-long { grid-column: 1 / -1; max-width: 46rem; }
.only dt { color: var(--text-2); }
.only dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.words { width: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.words th, .words td { width: 36%; padding: var(--space-3) var(--space-3); text-align: start; vertical-align: top; }
.words tbody tr { border-block-start: 1px solid var(--line); }
.words th { font-weight: var(--weight-text); color: var(--text-2); }
.words tbody th { width: 28%; padding-inline-start: 0; }
.words td { color: var(--text-2); overflow-wrap: anywhere; }
/* What would change is lit, and what it changes from stays beside it. */
.words__row--changes td { color: var(--text); }
.words__row--changes td:last-child { font-weight: var(--weight-name); background: color-mix(in srgb, var(--sky) 16%, transparent); border-radius: var(--corner-small); }
.words__mark { display: block; font-weight: var(--weight-text); color: var(--text-2); }
@media (max-width: 640px) {
    .words thead { display: none; }
    .words, .words tbody, .words tr, .words th, .words td { display: block; }
    .words tr { padding-block: var(--space-3); }
    .words th, .words td, .words tbody th { width: auto; padding: 0; }
    .words td { margin-block-start: var(--space-1); }
    .words__row--changes td:last-child { padding: var(--space-2) var(--space-3); }
    .words td[data-label]::before { content: attr(data-label); display: block; font-weight: var(--weight-text); color: var(--text-2); }
}
</style>
