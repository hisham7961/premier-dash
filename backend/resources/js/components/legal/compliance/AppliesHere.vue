<script setup>
/*
 * Which duties reach this entity, and what in each of them needs somebody.
 *
 * "Not known" is said as such and is never coloured as a pass: nobody having looked at customs is not
 * the business having no customs to deal with. A reason that several duties share is printed once,
 * under the table.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { appliesWord, modulePlace, said, sharedReasons, toneOf } from '../../../lib/compliance.js';
import { formatNumber } from '../../../lib/format.js';

const props = defineProps({
    modules: { type: Array, required: true },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
    /** The company does not exist yet, so what "applies" is what would. */
    planned: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const ORDER = ['applicable', 'unknown', 'not_applicable'];
const rows = computed(() => [...props.modules].sort((a, b) => (
    Number(b.permitted) - Number(a.permitted) || ORDER.indexOf(a.applicability.state) - ORDER.indexOf(b.applicability.state)
)));

const why = (module) => said(module.applicability, locale.value, 'basis');
const shared = computed(() => sharedReasons(rows.value, why));

const columns = computed(() => [
    { key: 'label', label: t('legal.compliance.duty'), primary: true },
    { key: 'applies', label: t('legal.compliance.appliesHere') },
    { key: 'attention', label: t('legal.compliance.needsAttention') },
    { key: 'entries', label: t('legal.compliance.entries'), numeric: true },
]);

/** What in one duty is wrong or unsettled, worst first, each with its count. */
function attention({ standing }) {
    if (!standing) return [];

    const { requirements, entries, waiting } = standing;

    return [
        ['danger', 'expired', entries.expired],
        ['danger', 'notMet', requirements.not_met],
        ['danger', 'listed', waiting.listed],
        ['danger', 'faults', waiting.faults],
        ['warning', 'names', waiting.names],
        ['warning', 'notCounted', entries.not_counted],
        ['warning', 'expiring', entries.expiring],
        ['warning', 'blocked', requirements.blocked],
        ['warning', 'needsReview', requirements.needs_review],
        ['info', 'notAssessed', requirements.unknown],
    ].filter(([, , n]) => n > 0).map(([tone, key, n]) => ({
        tone, key, words: isolateFigures(tn(`legal.compliance.attention.${key}`, n, { n: formatNumber(n, { locale: locale.value }) })),
    }));
}
</script>

<template>
  <div>
    <DataTable :columns="columns" :rows="rows" row-key="key">
      <template #cell-label="{ row }">
        <router-link v-if="row.permitted" :to="modulePlace(workspace, row.key, entity)" class="name">{{ said(row, locale) }}</router-link>
        <span v-else class="name name--closed">{{ said(row, locale) }}</span>
      </template>
      <template #cell-applies="{ row }">
        <template v-if="row.permitted">
          <StatusChip :tone="toneOf(row.applicability.state === 'unknown' ? 'undecided' : row.applicability.state)" :label="t(appliesWord(row.applicability.state, planned))" />
          <span v-if="!shared.has(why(row))" class="why">{{ why(row) }}</span>
        </template>
        <span v-else class="closed">{{ t('legal.compliance.closed') }}</span>
      </template>
      <template #cell-attention="{ row }">
        <span v-if="attention(row).length > 0" class="flags">
          <StatusChip v-for="one in attention(row)" :key="one.key" :tone="one.tone" :label="one.words" />
        </span>
      </template>
      <template #cell-entries="{ row }">
        <template v-if="row.standing && row.record_kinds.length > 0">{{ formatNumber(row.standing.entries.live, { locale }) }}</template>
      </template>
    </DataTable>
    <ul v-if="shared.size > 0" class="shared">
      <li v-for="reason in shared" :key="reason">
        <strong>{{ t(appliesWord(rows.find((row) => why(row) === reason).applicability.state, planned)) }}</strong>
        {{ reason }}
      </li>
    </ul>
  </div>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
a.name:hover { text-decoration: underline; }
.name--closed { color: var(--text-muted); }
.why { display: block; max-width: 30rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.closed { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.flags { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); }
.shared { margin: 0; padding: var(--space-3) var(--space-3); list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); border-block-start: 1px solid var(--border); }
.shared strong { font-weight: 500; color: var(--text); }
.shared strong::after { content: ':'; }
/* The reason is the first thing on the duty's own page. Twelve of them make ten screens of a phone. */
@media (max-width: 640px) { .why { display: none; } .shared { padding-inline: 0; border: 0; } .flags { justify-content: flex-end; } }
</style>
