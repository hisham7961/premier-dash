<script setup>
/*
 * What is asked of the business, in one group for each kind of thing that asks: the law, a contract,
 * a platform's rules, a policy of its own, guidance.
 *
 * The groups are never added together. A duty of law nobody has assessed and a habit the business
 * set itself are not two halves of one figure, and a share over both would say they were. Nor is
 * what is asked of one company added to what is asked of another: over several, a group has no count.
 */
import { computed } from 'vue';
import DateDue from './DateDue.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { quoted, requirementPlace, said, standingOf, together, toneOf, wordFor } from '../../../lib/compliance.js';
import { companyOf } from '../../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    requirements: { type: Array, required: true },
    /** The closed lists of words that came with them. */
    words: { type: Object, required: true },
    workspace: { type: String, required: true },
    /** The one company they are asked of. Over several each row names its own. */
    entity: { type: Number, default: null },
    /** Module names by key, where the rows come from several modules. */
    modules: { type: Object, default: null },
    /** How many of each group stand where, as the server counts them, when the rows are only some of the group. */
    totals: { type: Array, default: null },
    /** Whether the groups start open. */
    open: { type: Boolean, default: true },
});

const { t, tn, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });

/* A column no row fills is room the titles can have. */
const dated = computed(() => props.requirements.some((row) => row.due_on && row.retired_at === null));
const owned = computed(() => props.requirements.some((row) => row.owner));

const groups = computed(() => props.words.source_classes
    .map((one) => ({ ...one, rows: props.requirements.filter((row) => row.source_class === one.value) }))
    .filter((group) => group.rows.length > 0)
    .map((group) => {
        const standing = group.rows.filter((row) => row.retired_at === null);
        const by = props.totals?.find((one) => one.source_class === group.value)?.by_status
            ?? Object.fromEntries(props.words.statuses.map(({ value }) => [value, standing.filter((row) => row.status === value).length]));

        return { ...group, ...standingOf(by, props.words.statuses), ended: group.rows.length - standing.length };
    }));

/** Where the duty comes from, in the few words a list has room for. */
function origin(row) {
    const source = row.source ?? {};

    if (row.source_class === 'statute') {
        const cited = source.citations?.[0];

        return cited ? together([said(cited, locale.value, 'source'), cited.article], locale.value) : t('legal.compliance.requirement.noCitation');
    }
    if (row.source_class === 'platform_rule') {
        const from = together([wordFor(props.words.platforms, source.platform, locale.value), source.document_title ?? source.document_reference], locale.value);

        return t('legal.compliance.requirement.readOn', { source: from, date: formatDate(source.document_retrieved_on, locale.value) });
    }
    if (row.source_class === 'contract') return source.counterparty_withheld ? t('legal.compliance.nameWithheld') : quoted(source.counterparty);
    if (row.source_class === 'internal_policy') return t('legal.compliance.requirement.approvedByOn', { name: quoted(source.approved_by_name), date: formatDate(source.approved_on, locale.value) });

    return quoted(source.issuer);
}
</script>

<template>
  <div class="groups" :class="{ 'groups--dated': dated, 'groups--owned': owned }">
    <details v-for="group in groups" :key="group.value" class="group" :open="open">
      <summary class="group__head">
        <span class="group__name">{{ said(group, locale) }}</span>
        <span v-if="entity !== null" class="group__counts">
          <span v-if="group.owed > 0" class="group__share">{{ isolateFigures(t('legal.compliance.requirement.metOf', { met: count(group.met), of: count(group.owed) })) }}</span>
          <span v-for="one in group.counts" :key="one.value" class="group__count">{{ isolateFigures(t('legal.compliance.countOf', { what: wordFor(words.statuses, one.value, locale), n: count(one.n) })) }}</span>
        </span>
      </summary>

      <ul class="rows">
        <li v-for="row in group.rows" :key="row.id" class="row" :class="{ 'row--ended': row.retired_at !== null }">
          <div class="row__what">
            <router-link :to="requirementPlace(workspace, row.module, row.id, entity ?? row.legal_entity_id)" class="row__title"><bdi>{{ said(row, locale, 'title') }}</bdi></router-link>
            <p class="row__from">
              <bdi v-if="entity === null" class="row__company">{{ companyOf(row, locale) }}</bdi>
              <bdi v-if="modules">{{ modules[row.module] }}</bdi>
              <span>{{ origin(row) }}</span>
              <bdi v-if="row.jurisdiction">{{ said(row.jurisdiction, locale, 'name') }}</bdi>
            </p>
            <p v-if="row.applicability === 'undecided'" class="row__why">
              {{ said(row, locale, 'applicability_reason') }}
              <template v-if="said(row, locale, 'missing_facts')">{{ said(row, locale, 'missing_facts') }}</template>
            </p>
            <p v-else-if="said(row, locale, 'status_reason')" class="row__why">{{ said(row, locale, 'status_reason') }}</p>
          </div>
          <span class="row__status">
            <StatusChip v-if="row.retired_at !== null" tone="neutral" :label="t('legal.compliance.requirement.noLongerAsked')" />
            <StatusChip v-else-if="row.applicability === 'undecided'" :tone="toneOf('undecided')" :label="said(row, locale, 'applicability_label')" />
            <StatusChip v-else :tone="toneOf(row.status)" :label="said(row, locale, 'status_label')" />
          </span>
          <DateDue v-if="row.due_on && row.retired_at === null" :on="row.due_on" class="row__due" />
          <bdi v-if="row.owner" class="row__owner">{{ row.owner.name }}</bdi>
        </li>
      </ul>
      <p v-if="group.ended > 0" class="group__ended">{{ isolateFigures(tn('legal.compliance.requirement.ended', group.ended, { n: count(group.ended) })) }}</p>
    </details>
  </div>
</template>

<style scoped>
.groups { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.group + .group { border-block-start: 1px solid var(--border); }
.group__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 16px; padding: 12px 16px; background: var(--surface-sunken); cursor: pointer; }
.group__head::-webkit-details-marker { display: none; }
.group__name { flex: 1 1 14rem; font-size: 14px; font-weight: 600; color: var(--text); }
.group__name::before { content: '+'; display: inline-block; width: 1.25rem; font-weight: 500; color: var(--text-muted); }
.group[open] > .group__head .group__name::before { content: '\2212'; }
.group__counts { display: flex; flex-wrap: wrap; gap: 0 14px; font-size: 13px; color: var(--text-muted); }
.group__share { font-weight: 600; color: var(--text); }
.rows { margin: 0; padding: 0; list-style: none; }
.row { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 16px; padding: 12px 16px; border-block-start: 1px solid var(--border); }
.row__what { flex: 1 0 100%; min-width: 0; }
.row__due { font-size: 13.5px; }
.row__title { font-size: 14.5px; font-weight: 600; line-height: 1.6; color: var(--text); text-decoration: none; }
.row__title:hover { text-decoration: underline; }
.row__from { display: flex; flex-wrap: wrap; gap: 0 14px; margin: 2px 0 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.row__company { font-weight: 600; color: var(--text); }
.row__why { margin: 4px 0 0; max-width: 44rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.row__owner { font-size: 13px; color: var(--text-muted); }
.row--ended .row__title { font-weight: 500; color: var(--text-muted); }
.group__ended { margin: 0; padding: 8px 16px 12px; font-size: 13px; color: var(--text-muted); }
/* The same three columns in every group, so that a status is found under the one above it. */
@media (min-width: 900px) {
  .groups {
    --due: 0rem;
    --owner: 0rem;
  }
  .row { display: grid; grid-template-columns: minmax(0, 1fr) 8.5rem var(--due) var(--owner); }
  .groups--dated { --due: 11.5rem; }
  .groups--owned { --owner: 7.5rem; }
  .row__status { grid-column: 2; }
  .row__due { grid-column: 3; }
  .row__owner { grid-column: 4; }
}
</style>
