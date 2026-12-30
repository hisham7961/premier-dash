<script setup>
/*
 * What each check said about one stretch of a company's books.
 *
 * What was found leads, what could not be looked at follows with its reasons, and the checks that
 * found nothing, or that this reader may not open, are counted and named only when asked for. They
 * are never folded together: a check that could not be made has not found nothing.
 */
import { computed, useSlots } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FirstFew from '../../FirstFew.vue';
import LeftOut from './LeftOut.vue';
import NothingFound from './NothingFound.vue';
import NoteLine from '../../ui/NoteLine.vue';
import ReasonList from './ReasonList.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import TileGrid from '../../layout/TileGrid.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { byReason, inLanguage, outcomesOf } from '../../../lib/legalAudit.js';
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

const value = (check) => (props.counts === 'standing' ? check.open : check.affected) ?? 0;
/** The most any of them found: the rows of all three kinds stand on one scale. */
const largest = computed(() => Math.max(1, ...rows.value.map(value)));
/** How grave a check is stands once over those that are, and not in each row. The rows that are shown at first are the gravest. */
const groupsOf = (shown) => WORST.map((kind) => ({ kind, all: rows.value.filter(({ severity }) => severity === kind).length, rows: shown.filter(({ severity }) => severity === kind) })).filter((group) => group.rows.length > 0);
const MARKS = { urgent: 'alert', notable: 'watch', informational: 'info' };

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
    <FirstFew v-else v-slot="{ rows: shown }" :rows="rows" :most="10">
      <section v-for="group in groupsOf(shown)" :key="group.kind" class="found" :class="`found--${group.kind}`">
        <h3><UiIcon :name="MARKS[group.kind]" :size="16" />{{ t(`legal.audit.severity.${group.kind}`) }}<span>{{ number(group.all) }}</span></h3>
        <ul>
          <li v-for="row in group.rows" :key="row.check">
            <router-link :to="to(row)">
              <span class="found__name">{{ titled(row) }}<small v-if="counts === 'standing' && beside(row)">{{ isolateFigures(beside(row)) }}</small></span>
              <b><span class="sr-only">{{ t(counts === 'standing' ? 'legal.audit.col.open' : 'legal.audit.col.findings') }}: </span>{{ counts === 'standing' ? number(row.open) : isolateFigures(affected(row)) }}</b>
              <i aria-hidden="true"><s v-if="value(row) > 0" :style="{ inlineSize: `${Math.max(1, (value(row) / largest) * 100)}%` }" /></i>
            </router-link>
          </li>
        </ul>
      </section>
    </FirstFew>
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
/* A check is a row that is pressed whole: its name, how many it found, and a mark on the scale of all of them. */
.found + .found { margin-block-start: var(--space-5); }
.found h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--severity); }
.found h3 span { font-weight: 400; color: var(--text-3); }
.found--urgent { --severity: var(--critical); --mark: var(--coral-fill); }
.found--notable { --severity: var(--watch); --mark: var(--amber-fill); }
.found--informational { --severity: var(--text-2); --mark: var(--text-3); }
.found ul { margin: 0; padding: 0; list-style: none; }
.found a { display: grid; grid-template-columns: minmax(0, 1fr) minmax(3.5em, auto) minmax(0, 34%); align-items: center; gap: var(--space-1) var(--space-4); min-block-size: 44px; padding-block: var(--space-1); color: inherit; text-decoration: none; }
.found a:hover .found__name { text-decoration: underline; text-underline-offset: 4px; }
.found__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-head); }
.found__name small { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.found b { font-size: var(--type-3); font-weight: var(--weight-figure); text-align: end; }
.found i { display: block; block-size: 10px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.found s { display: block; block-size: 100%; border-radius: inherit; background: var(--mark); }
@media (max-width: 640px) {
    .found a { grid-template-columns: minmax(0, 1fr) auto; padding-block: var(--space-2); }
    .found i { grid-column: 1 / -1; }
}
.settle { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.more { align-self: start; }
.quiet { margin-block-start: var(--space-3); }
.quiet > :deep(:not(:first-child)) { border-block-start: 0; }
.quiet__partial { display: grid; gap: var(--space-3); }
.quiet__names { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.quiet__names span { margin-inline-start: var(--space-2); color: var(--text-subtle); }
</style>
