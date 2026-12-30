<script setup>
/*
 * What is asked of the business, in one group for each kind of thing that asks: the law, a contract,
 * a platform's rules, a policy of its own, guidance.
 *
 * The groups are never added together. A duty of law nobody has assessed and a habit the business
 * set itself are not two halves of one figure, and a share over both would say they were. Nor is
 * what is asked of one company added to what is asked of another: over several, a group has no count
 * and its rows stand under the company they are asked of. How most rows of a group stand is said once over them.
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

/** How a row stands, in the word and the tone its mark has. */
function stands(row) {
    if (row.retired_at !== null) return { key: 'ended', tone: 'neutral', label: t('legal.compliance.requirement.noLongerAsked') };
    if (row.applicability === 'undecided') return { key: 'undecided', tone: toneOf('undecided'), label: said(row, locale.value, 'applicability_label') };

    return { key: row.status, tone: toneOf(row.status), label: said(row, locale.value, 'status_label') };
}
/** What more than half of at least three rows say, so that only a row that differs writes its own. */
function usualOf(rows) {
    const all = rows.map(stands);
    const most = all.find(({ key }) => all.filter((one) => one.key === key).length > all.length / 2);

    return rows.length >= 3 && most ? most : null;
}
/** Over several companies the rows of each stand together under its name. */
function byCompany(rows) {
    if (props.entity !== null) return [{ key: 'one', name: null, rows }];

    return [...new Set(rows.map((row) => row.legal_entity_id))].map((key) => {
        const own = rows.filter((row) => row.legal_entity_id === key);

        return { key, name: companyOf(own[0], locale.value), rows: own };
    });
}

const groups = computed(() => props.words.source_classes
    .map((one) => ({ ...one, rows: props.requirements.filter((row) => row.source_class === one.value) }))
    .filter((group) => group.rows.length > 0)
    .map((group) => {
        const standing = group.rows.filter((row) => row.retired_at === null);
        const by = props.totals?.find((one) => one.source_class === group.value)?.by_status
            ?? Object.fromEntries(props.words.statuses.map(({ value }) => [value, standing.filter((row) => row.status === value).length]));

        return { ...group, ...standingOf(by, props.words.statuses), ended: group.rows.length - standing.length, usual: usualOf(group.rows), parts: byCompany(group.rows) };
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
  <div class="groups" :class="{ 'groups--dated': dated, 'groups--owned': owned, 'groups--several': entity === null }">
    <details v-for="group in groups" :key="group.value" class="group" :open="open">
      <summary class="group__head">
        <span class="group__name">{{ said(group, locale) }}</span>
        <span v-if="entity !== null && group.owed > 0" class="group__bar" aria-hidden="true">
          <i v-for="one in group.counts.filter((each) => each.value !== 'not_applicable')" :key="one.value" :class="[`is-${one.value}`, { hatched: one.value === 'unknown' }]" :style="{ flexGrow: one.n }" />
          <i v-if="group.met > 0" class="is-met" :style="{ flexGrow: group.met, order: -1 }" />
        </span>
        <span v-if="entity !== null" class="group__counts">
          <span v-if="group.owed > 0" class="group__share">{{ isolateFigures(t('legal.compliance.requirement.metOf', { met: count(group.met), of: count(group.owed) })) }}</span>
          <span v-for="one in group.counts" :key="one.value" class="group__count">{{ isolateFigures(t('legal.compliance.countOf', { what: wordFor(words.statuses, one.value, locale), n: count(one.n) })) }}</span>
        </span>
      </summary>

      <p v-if="group.usual" class="group__usual">{{ t('legal.frame.sameForMost', { name: t('legal.compliance.report.status'), value: group.usual.label }) }}</p>
      <div v-for="part in group.parts" :key="part.key" class="part">
      <h4 v-if="part.name" class="part__company"><bdi>{{ part.name }}</bdi></h4>
      <ul class="rows">
        <li v-for="row in part.rows" :key="row.id" class="row" :class="{ 'row--ended': row.retired_at !== null }">
          <div class="row__what">
            <router-link :to="requirementPlace(workspace, row.module, row.id, entity ?? row.legal_entity_id)" class="row__title"><bdi>{{ said(row, locale, 'title') }}</bdi></router-link>
            <p class="row__from">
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
            <span v-if="stands(row).key === group.usual?.key" class="sr-only">{{ stands(row).label }}</span>
            <StatusChip v-else :tone="stands(row).tone" :label="stands(row).label" />
          </span>
          <DateDue v-if="row.due_on && row.retired_at === null" :on="row.due_on" class="row__due" />
          <bdi v-if="row.owner" class="row__owner">{{ row.owner.name }}</bdi>
        </li>
      </ul>
      </div>
      <p v-if="group.ended > 0" class="group__ended">{{ isolateFigures(tn('legal.compliance.requirement.ended', group.ended, { n: count(group.ended) })) }}</p>
    </details>
  </div>
</template>

<style scoped>
.groups { display: grid; gap: var(--space-4); min-inline-size: 0; }
.group__head { display: grid; grid-template-columns: auto minmax(0, 14rem) minmax(4rem, 1fr) minmax(0, 17rem); align-items: center; gap: var(--space-1) var(--space-4); cursor: pointer; }
.group__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
/* How much of what this one asks is met, as one bar: what is met solid, what is failed in coral, what nobody has judged hatched. */
.group__bar { display: flex; gap: var(--space-1); block-size: var(--space-3); min-inline-size: 0; }
.group__bar i { flex: 1 1 0; min-inline-size: var(--space-2); border-radius: var(--corner-mark); }
.group__bar i:not(.hatched) { background: var(--watch); }
.group__bar i.is-met { background: var(--sky); }
.group__bar i.is-not_met { background: var(--coral); }
.group__counts { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.group__share { font-weight: var(--weight-name); color: var(--text); }
.rows { margin: 0; padding: 0; list-style: none; }
.rows { display: grid; gap: var(--space-4); padding-block: var(--space-3) var(--space-2); padding-inline-start: var(--space-4); border-inline-start: 2px solid var(--line); margin-block-start: var(--space-3); }
.row { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-4); }
.row__what { flex: 1 0 100%; min-width: 0; }
.row__due { font-size: var(--type-1); }
.row__title { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); text-decoration: none; }
.row__title:hover { text-decoration: underline; }
.row__from { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.group__usual { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.part__company { margin: var(--space-4) 0 0; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.row__why { margin: var(--space-1) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.row__owner { font-size: var(--type-1); color: var(--text-2); }
.row--ended .row__title { font-weight: var(--weight-name); color: var(--text-2); }
.group__ended { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); }
/* The same three columns in every group, so that a status is found under the one above it. */
@media (max-width: 720px) { .group__head { grid-template-columns: auto minmax(0, 1fr) minmax(4rem, 6rem); } .group__counts { grid-column: 2 / -1; } }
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
/* Over several companies a row has its marks under its name, and two rows stand side by side. */
@media (min-width: 1100px) {
  .groups--several .rows { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-7); }
  .groups--several .row { display: flex; align-content: flex-start; }
}
</style>
