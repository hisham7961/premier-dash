<script setup>
/*
 * Entries of one register, one under the other: the name, what is wrong with it in the sentence the server found, and its days at the
 * end of the line. How it stands is a word only where that is not the usual. Whoever looks after all of them is said once, by the register; a sentence that holds for every one of them stands
 * once over them.
 */
import { computed } from 'vue';
import EntryDates from './EntryDates.vue';
import StatusChip from '../../StatusChip.vue';
import { useI18n } from '../../../i18n/index.js';
import { entryName, entrySummary, recordPlace, referenceOf, said, toneOf } from '../../../lib/compliance.js';
import { companyOf } from '../../../lib/everyCompany.js';
import { formatList } from '../../../lib/format.js';

const props = defineProps({
    kind: { type: Object, required: true },
    rows: { type: Array, required: true },
    workspace: { type: String, required: true },
    /** The company they are of. Over several, null: each names its own. */
    entity: { type: Number, default: null },
    /** Whether each says who looks after it. */
    owned: { type: Boolean, default: true },
    /** They stand under the word already. */
    quiet: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const words = computed(() => ({ t, locale: locale.value }));

/** What is wrong, in sentences. */
function wrong(record) {
    const names = Object.fromEntries(props.kind.fields.map((field) => [field.key, said(field, locale.value)]));

    return [
        ...record.findings.map((finding) => (locale.value === 'ar' ? finding.ar : finding.en)),
        ...(record.missing.length > 0 ? [t('legal.compliance.stillMissing', { fields: formatList(record.missing.map((key) => names[key] ?? key), locale.value) })] : []),
    ];
}
/** A sentence that is true of every one of them is said once, over them. */
const shared = computed(() => (props.rows.length > 1 ? wrong(props.rows[0]).filter((line) => props.rows.every((row) => wrong(row).includes(line))) : []));
</script>

<template>
  <p v-for="line in shared" :key="line" class="entries__all">{{ line }}</p>
  <ul class="entries">
    <li v-for="row in rows" :key="row.id" class="entry" :class="`is-${toneOf(row.standing)}`">
      <div class="entry__what">
        <p class="entry__name">
          <router-link :to="recordPlace(workspace, row.module, row.id, entity ?? row.legal_entity_id)"><bdi>{{ entryName(kind, row, words) }}</bdi></router-link>
          <StatusChip v-if="!quiet" :tone="toneOf(row.standing)" :label="said(row, locale, 'standing_label')" />
        </p>
        <p class="entry__about">
          <bdi v-if="entity === null" class="entry__company">{{ companyOf(row, locale) }}</bdi>
          <span v-if="!row.names_people && entrySummary(kind, row, words)">{{ entrySummary(kind, row, words) }}</span>
          <span v-if="row.reference">{{ referenceOf(kind, row, locale).label }} <bdi class="mono">{{ row.reference }}</bdi></span>
          <span v-if="!['active', 'retired', 'superseded'].includes(row.status)">{{ said(row, locale, 'status_label') }}</span>
          <template v-if="owned"><bdi v-if="row.owner">{{ row.owner.name }}</bdi><span v-else>{{ t('legal.compliance.nobody') }}</span></template>
        </p>
        <p v-for="line in wrong(row).filter((one) => !shared.includes(one))" :key="line" class="entry__wrong">{{ line }}</p>
      </div>
      <EntryDates class="entry__dates" :record="row" :kind="kind" />
    </li>
  </ul>
</template>

<style scoped>
.entries__all { margin: 0; max-inline-size: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.entries { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.entry { display: grid; gap: var(--space-1) var(--space-6); }
.entry__what { min-inline-size: 0; }
.entry p { margin: 0; }
.entry__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
.entry__name a { color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.entry__name a:hover { text-decoration: underline; }
.entry__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.entry__company { font-weight: var(--weight-name); color: var(--text); }
.entry__wrong { max-inline-size: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.entry__dates { font-size: var(--type-1); }
@container (min-width: 44rem) {
    .entry { grid-template-columns: minmax(0, 1fr) minmax(12rem, 17rem); }
    .entry__dates { text-align: end; }
}
</style>
