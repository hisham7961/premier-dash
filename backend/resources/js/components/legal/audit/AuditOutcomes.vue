<script setup>
/*
 * What each check said about one stretch of a company's books.
 *
 * What was found leads, what could not be looked at follows with its reasons, and the checks that
 * found nothing, or that this reader may not open, are counted and named only when asked for. They
 * are never folded together: a check that could not be made has not found nothing.
 */
import { computed, useSlots } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import LeftOut from './LeftOut.vue';
import NothingFound from './NothingFound.vue';
import NoteLine from '../../ui/NoteLine.vue';
import ReasonList from './ReasonList.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { byReason, inLanguage, outcomesOf, SEVERITY_TONES } from '../../../lib/legalAudit.js';
import { inView } from '../../../lib/share.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    checks: { type: Array, required: true },
    withheld: { type: Array, default: () => [] },
    title: { type: String, required: true },
    /** `standing`: how many findings are open now. `run`: how many records this run named. */
    counts: { type: String, default: 'standing' },
    /** The page of one check: `(check) => location`. */
    to: { type: Function, required: true },
    companyId: { type: Number, required: true },
    /** The reader may say what each account is for, which is what some checks wait for. */
    mayClassify: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const outcomes = computed(() => outcomesOf(props.checks));

const number = (value) => formatNumber(value ?? 0, { locale: locale.value });
const titled = (check) => inLanguage(locale.value, check.title, check.title_ar);

const WORST = ['urgent', 'notable', 'informational'];

const rows = computed(() => (props.counts === 'standing'
    ? props.checks.filter((check) => check.open + check.explained > 0)
    : outcomes.value.found
).slice().sort((a, b) => WORST.indexOf(a.severity) - WORST.indexOf(b.severity)
    || (b.open ?? b.affected) - (a.open ?? a.affected)));

const columns = computed(() => [
    { key: 'check', label: t('legal.audit.col.check'), primary: true, prose: true },
    { key: 'severity', label: t('legal.audit.col.severity') },
    props.counts === 'standing'
        ? { key: 'open', label: t('legal.audit.col.open'), numeric: true, share: inView(rows.value, (row) => row.open), hue: 'amber' }
        // The cells are sentences, `300 or more`, and stand under their heading all the same.
        : { key: 'affected', label: t('legal.audit.col.findings'), numeric: true, sentence: true, align: 'end', share: inView(rows.value, (row) => row.affected), hue: 'amber' },
]);

const many = (key, count) => count > 0 && tn(`legal.audit.${key}`, count, { n: number(count) });

/** What is new among them and what has been explained, where there is any of either. */
const beside = (check) => formatList([many('freshHere', check.new), many('explainedHere', check.explained)].filter(Boolean), locale.value);

/** `300 or more`: a check stops naming records at a limit, and the count is then the least there are. */
const affected = (check) => (check.capped ? t('legal.audit.atLeast', { n: number(check.affected) }) : number(check.affected));

const unread = computed(() => byReason(outcomes.value.notMade, locale.value).map((group) => ({
    ...group,
    names: group.rows.map(titled),
})));

/** Where somebody who may can settle what some of them wait for. */
const slots = useSlots();
const settle = computed(() => (props.mayClassify && opens('/admin/accounts') && outcomes.value.notMade.some(({ code }) => code === 'accounts_not_named')
    ? { name: 'admin.accounts', query: { side: 'roles', company: props.companyId } }
    : null));

/** A check that was made, and did not judge all of what it met. */
const partial = computed(() => props.checks.filter(({ unjudged }) => unjudged?.length > 0));

const quiet = computed(() => [
    { key: 'clean', title: tn('legal.audit.nothingFound', outcomes.value.clean.length), checks: outcomes.value.clean },
    { key: 'none', title: tn('legal.audit.nothingOfTheKind', outcomes.value.nothingOfTheKind.length), checks: outcomes.value.nothingOfTheKind },
    { key: 'later', title: tn('legal.audit.notReached', outcomes.value.notReached.length), checks: outcomes.value.notReached },
    { key: 'withheld', title: many('withheld', props.withheld.length), checks: props.withheld },
].filter(({ checks }) => checks.length > 0));
/** What stands beside what was found: what could not be looked at, and what is folded away. */
const hasMore = computed(() => unread.value.length + partial.value.length + quiet.value.length > 0 || Boolean(slots.about));
</script>

<template>
  <TileGrid>
  <Tile :title="title" :wide="hasMore ? 7 : 12">
    <NothingFound v-if="rows.length === 0" :text="t('legal.audit.foundNone')" />
    <DataTable v-else :columns="columns" :rows="rows" row-key="check" :row-to="to" :most="10">
      <template #cell-check="{ row }">
        <router-link :to="to(row)" class="name" @click.stop>{{ titled(row) }}</router-link>
        <span v-if="counts === 'standing' && beside(row)" class="beside">{{ isolateFigures(beside(row)) }}</span>
      </template>
      <template #cell-severity="{ row }">
        <StatusChip :tone="SEVERITY_TONES[row.severity]" :label="t(`legal.audit.severity.${row.severity}`)" />
      </template>
      <template #cell-open="{ row }">{{ number(row.open) }}</template>
      <template #cell-affected="{ row }">{{ isolateFigures(affected(row)) }}</template>
    </DataTable>
  </Tile>

  <Tile v-if="hasMore" class="more" :wide="5" :title="unread.length > 0 ? t('legal.audit.notMade') : t('legal.audit.others')">
    <NoteLine v-if="unread.length > 0" :notes="[t('legal.audit.notMadeBody')]" />
    <ReasonList v-if="unread.length > 0" :groups="unread">
      <template v-if="settle" #default><router-link :to="settle" class="settle">{{ t('legal.audit.classify') }}</router-link></template>
    </ReasonList>

  <div v-if="partial.length + quiet.length > 0 || $slots.about" class="quiet">
    <ExplainNotes v-if="partial.length > 0" :title="isolateFigures(tn('legal.audit.unjudged', partial.length, { n: number(partial.length) }))">
      <div class="quiet__partial">
        <LeftOut v-for="check in partial" :key="check.check" :title="titled(check)" :notes="check.unjudged" />
      </div>
    </ExplainNotes>
    <ExplainNotes v-for="one in quiet" :key="one.key" :title="isolateFigures(one.title)">
      <ul class="quiet__names">
        <li v-for="check in one.checks" :key="check.check">
          {{ titled(check) }}
          <span v-if="one.key === 'clean' && check.examined !== null">{{ isolateFigures(t('legal.audit.examined', { n: number(check.examined) })) }}</span>
        </li>
      </ul>
    </ExplainNotes>
    <!-- The page's own explanation, last among what is folded away. -->
    <slot name="about" />
  </div>
  </Tile>
  </TileGrid>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); }
.name:hover { color: var(--brand-ink); }
.settle { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.beside { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.more { align-self: start; }
.quiet { margin-block-start: var(--space-3); }
.quiet > :deep(* + *) { border-block-start: 0; }
.quiet__partial { display: grid; gap: var(--space-3); }
.quiet__names { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.quiet__names span { margin-inline-start: var(--space-2); color: var(--text-subtle); }
</style>
