<script setup>
/*
 * Which areas reach this company, and what in each of them wants somebody.
 *
 * The areas stand under what is known of them: those that apply, those nobody has looked into, those that do not apply. Within
 * each, the one with the most to put right comes first, and those where nothing waits are named together in one line under them:
 * where an area applies that line says so, and where nobody knows whether it does it is only the names.
 * "Not known" is said as such and is drawn hatched, never as a pass: nobody having looked at customs is not the business having no
 * customs to deal with. A reason that several areas share is said once, under the word they stand under.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { appliesWord, modulePlace, said, sharedReasons } from '../../../lib/compliance.js';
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
const WEIGHT = { late: 100, watch: 10, open: 1 };
const why = (module) => said(module.applicability, locale.value, 'basis');
const shared = computed(() => sharedReasons(props.modules.filter((module) => module.permitted), why));

/** What in one area is wrong or unsettled, worst first, each with its count. */
function attention({ standing }) {
    if (!standing) return [];

    const { requirements, entries, waiting } = standing;

    return [
        ['late', 'expired', entries.expired],
        ['late', 'notMet', requirements.not_met],
        ['late', 'listed', waiting.listed],
        ['late', 'faults', waiting.faults],
        ['watch', 'names', waiting.names],
        ['watch', 'notCounted', entries.not_counted],
        ['watch', 'expiring', entries.expiring],
        ['watch', 'blocked', requirements.blocked],
        ['watch', 'needsReview', requirements.needs_review],
        ['open', 'notAssessed', requirements.unknown],
    ].filter(([, , n]) => n > 0).map(([look, key, n]) => ({
        look, key, n, words: isolateFigures(tn(`legal.compliance.attention.${key}`, n, { n: formatNumber(n, { locale: locale.value }) })),
    }));
}

const rowOf = (module) => {
    const wants = module.permitted ? attention(module) : [];

    return {
        key: module.key,
        name: said(module, locale.value),
        to: module.permitted ? modulePlace(props.workspace, module.key, props.entity) : null,
        why: module.permitted && !shared.value.has(why(module)) ? why(module) : null,
        wants,
        weight: wants.reduce((sum, one) => sum + WEIGHT[one.look] * one.n, 0),
        onFile: module.permitted && module.standing && module.record_kinds.length > 0 ? formatNumber(module.standing.entries.live, { locale: locale.value }) : null,
    };
};

const groups = computed(() => ORDER.map((state) => {
    const of = props.modules.filter((module) => module.permitted && module.applicability.state === state);
    const rows = of.map(rowOf).sort((a, b) => b.weight - a.weight);
    const reasons = [...new Set(of.map(why).filter((reason) => shared.value.has(reason)))];

    return {
        state, word: t(appliesWord(state, props.planned)), reasons,
        rows: rows.filter((row) => row.wants.length > 0 || row.why),
        calm: rows.filter((row) => row.wants.length === 0 && !row.why),
    };
}).filter((group) => group.rows.length + group.calm.length > 0));
const closed = computed(() => props.modules.filter((module) => !module.permitted).map(rowOf));
</script>

<template>
  <div class="areas">
    <section v-for="group in groups" :key="group.state" class="areas__group" :class="`is-${group.state}`">
      <header class="areas__head">
        <h4><i aria-hidden="true" :class="{ hatched: group.state === 'unknown' }" />{{ group.word }}</h4>
        <p v-for="reason in group.reasons" :key="reason">{{ reason }}</p>
      </header>
      <ul v-if="group.rows.length > 0" class="areas__rows">
        <li v-for="row in group.rows" :key="row.key">
          <div class="areas__what">
            <router-link :to="row.to" class="areas__name">{{ row.name }}</router-link>
            <p v-if="row.why" class="areas__why">{{ row.why }}</p>
          </div>
          <ul v-if="row.wants.length > 0" class="areas__wants">
            <li v-for="one in row.wants" :key="one.key" :class="`is-${one.look}`"><i aria-hidden="true" :class="{ hatched: one.look === 'open' }" />{{ one.words }}</li>
          </ul>
          <span v-if="row.onFile !== null" class="areas__file"><b class="num">{{ row.onFile }}</b> {{ t('legal.compliance.entries') }}</span>
        </li>
      </ul>
      <ul v-if="group.calm.length > 0" class="areas__calm" :aria-label="group.state === 'applicable' ? t('legal.compliance.nothingWaits') : group.word">
        <li v-if="group.state === 'applicable'" aria-hidden="true">{{ t('legal.compliance.nothingWaits') }}</li>
        <li v-for="row in group.calm" :key="row.key"><router-link :to="row.to">{{ row.name }}</router-link></li>
      </ul>
    </section>
    <ul v-if="closed.length > 0" class="areas__rows areas__rows--closed">
      <li v-for="row in closed" :key="row.key">
        <div class="areas__what"><span class="areas__name">{{ row.name }}</span><p class="areas__why">{{ t('legal.compliance.closed') }}</p></div>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.areas { display: grid; gap: var(--space-6); min-inline-size: 0; }
.areas__group { display: grid; gap: var(--space-3); min-inline-size: 0; }
.areas__head h4 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.areas__head i { inline-size: var(--space-3); block-size: var(--space-3); border-radius: var(--corner-mark); }
.is-applicable .areas__head i { background: var(--sky); }
.is-not_applicable .areas__head i { box-shadow: inset 0 0 0 2px var(--text-3); }
.areas__head p { margin: var(--space-1) 0 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.areas__rows { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.areas__rows > li { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 4fr) minmax(5rem, auto); align-items: baseline; gap: var(--space-1) var(--space-5); }
.areas__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
a.areas__name:hover { text-decoration: underline; }
.areas__rows--closed .areas__name { color: var(--text-2); }
.areas__why { margin: 0; max-inline-size: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.areas__wants { grid-column: 2; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.areas__wants li { display: inline-flex; align-items: center; gap: var(--space-2); }
.areas__wants i { flex: none; inline-size: var(--space-2); block-size: var(--space-2); border-radius: var(--corner-pill); }
.areas__wants .is-late i { background: var(--coral); }
.areas__wants .is-late { font-weight: var(--weight-name); }
.areas__wants .is-watch i { background: var(--watch); }
.areas__wants .is-open i { inline-size: var(--space-3); block-size: var(--space-3); border-radius: var(--corner-mark); }
.areas__file { grid-column: 3; justify-self: end; font-size: var(--type-1); color: var(--text-2); white-space: nowrap; }
.areas__file b { font-weight: var(--weight-name); color: var(--text); }
.areas__calm { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.areas__calm a { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.areas__calm a:hover { text-decoration: underline; }
@media (max-width: 720px) {
    .areas__rows > li { grid-template-columns: minmax(0, 1fr) auto; }
    .areas__wants { grid-column: 1 / -1; grid-row: 2; }
    .areas__file { grid-column: 2; grid-row: 1; }
    /* The reason is the first thing on the area's own page. Twelve of them make ten screens of a phone. */
    .areas__group.is-applicable .areas__why { display: none; }
}
</style>
