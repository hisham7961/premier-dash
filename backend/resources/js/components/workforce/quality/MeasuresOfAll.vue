<script setup>
/*
 * What was counted of the work of everybody in an office, one line an employee, one column a measure many of them share, in the order of the departments and
 * never of who is better. A cell is as full as its share, so whatever is not whole is seen at once. What is good when it is little is drawn in amber where
 * there is any. A measure of a few roles alone stands by its name in the last column. On a phone only what is not whole is said, and the rest opens.
 */
import { computed } from 'vue';
import CompareTable from '../../strategy/CompareTable.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { comma, inLocale } from '../../../lib/bilingual.js';
import { countsOf, markOf, measured } from '../../../lib/workforce/quality.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** `[{ name, staff }]`: only those of whom something was counted. */
    departments: { type: Array, required: true },
    toOne: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.measures.${key}`, values);
const isNarrow = useNarrow('bar');
/** A measure fewer than these have is a matter of their role and gets no column of its own. */
const SHARED = 3;
const everybody = computed(() => props.departments.flatMap(({ staff }) => staff));
const columns = computed(() => {
    const seen = new Map();
    for (const { measures } of everybody.value) for (const one of measures) if (measured(one, t, locale.value) !== null) seen.set(one.key, { one, count: (seen.get(one.key)?.count ?? 0) + 1 });

    return [...seen.values()].filter(({ count }) => count >= Math.min(SHARED, everybody.value.length)).sort((a, b) => Number(b.one.more_is_better) - Number(a.one.more_is_better) || b.count - a.count).map(({ one }) => ({ key: one.key, name: inLocale(one, 'name', locale.value) }));
});
const cell = (one) => {
    const { numerator: n, denominator: all, more_is_better: more } = one;
    const drawn = one.share !== null ? Number(one.share) : (n / all) * 100;

    return {
        key: one.key, name: inLocale(one, 'name', locale.value), said: measured(one, t, locale.value), full: Math.max(0, Math.min(100, drawn)), isAsHoped: more ? drawn >= 100 : drawn === 0, isUnwanted: !more, isShort: one.reaches === false,
        mark: one.state.code === 'verified' ? null : markOf('measure', one.state),
        below: [one.share === null ? null : countsOf(one, t, locale.value), one.target === null ? null : word(more ? 'goalUp' : 'goalDown', { goal: `${Number(one.target)}%` })].filter(Boolean).join(comma(locale.value)),
    };
};
const groups = computed(() => props.departments.map(({ name, staff }) => ({ name, staff: staff.map((one) => {
    const known = one.measures.filter((measure) => measured(measure, t, locale.value) !== null);
    const cells = known.map(cell);
    const unknown = one.measures.filter((measure) => !known.includes(measure));

    return {
        one, cells, in: Object.fromEntries(columns.value.map(({ key }) => [key, cells.find((each) => each.key === key) ?? { key, isAwaited: unknown.some((measure) => measure.key === key) }])),
        own: cells.filter(({ key }) => !columns.value.some((column) => column.key === key)), rest: cells.filter((each) => !each.isAsHoped),
        unknown: unknown.map((measure) => inLocale(measure, 'name', locale.value)),
    };
}) })));
const lines = computed(() => groups.value.flatMap(({ name, staff }) => staff.map((of) => ({ key: of.one.who.id, label: inLocale(of.one.who, 'name', locale.value), group: name, of }))));
/** What a mark in a cell means, once under them all. */
const marks = computed(() => [...new Map(groups.value.flatMap(({ staff }) => staff.flatMap(({ cells }) => cells)).filter(({ mark }) => mark).map(({ mark }) => [mark.icon, mark])).values()]);
</script>

<template>
  <Tile rank="lead" class="all" :title="t('workforce.quality.performance.counted')" :grips="grips">
    <CompareTable v-if="!isNarrow" class="all__grid" :things="columns" :lines="lines" :caption="t('workforce.quality.performance.counted')">
      <template #line="{ line }">
        <span class="all__who"><WhoFace :who="line.of.one.who" :size="32" /><span><OpenableName :to="toOne(line.of.one)"><bdi>{{ line.label }}</bdi></OpenableName><small>{{ inLocale(line.of.one.who, 'title', locale) }}</small></span></span>
        <span v-if="line.of.own.length > 0" class="all__own">{{ t('workforce.quality.performance.ofRole') }}<span v-for="each in line.of.own" :key="each.key">{{ each.name }} <b>{{ isolateFigures(each.said) }}</b></span></span>
      </template>
      <template v-for="row in lines" :key="row.key" #[`cell-${row.key}`]="{ thing, line }">
        <div v-for="each in [line.of.in[thing.key]]" :key="each.key" :class="{ 'is-hoped': each.isAsHoped, 'is-unwanted': each.isUnwanted }">
          <template v-if="each.said">
            <span class="all__bar" aria-hidden="true"><i :style="{ inlineSize: `${each.full}%` }" /></span>
            <span class="all__said">{{ isolateFigures(each.said) }}<UiIcon v-if="each.mark" :name="each.mark.icon" :size="12" :label="inLocale({ word: each.mark.en, word_ar: each.mark.ar }, 'word', locale)" /></span>
            <small v-if="each.below">{{ isolateFigures(each.below) }}</small><strong v-if="each.isShort">{{ word('short') }}</strong>
          </template>
          <span v-else-if="each.isAwaited" class="all__awaited"><span class="sr-only">{{ t('workforce.quality.performance.notYet') }}</span></span>
        </div>
      </template>
    </CompareTable>
    <template v-else>
      <section v-for="group in groups" :key="group.name">
        <h3>{{ group.name }}</h3>
        <details v-for="line in group.staff" :key="line.one.who.id">
          <summary>
            <WhoFace :who="line.one.who" :size="40" />
            <span class="all__line"><b><bdi>{{ inLocale(line.one.who, 'name', locale) }}</bdi></b><small>{{ inLocale(line.one.who, 'title', locale) }}</small>
              <span v-for="each in line.rest" :key="each.key" class="all__less" :class="{ 'is-unwanted': each.isUnwanted }"><span>{{ each.name }}</span> <b>{{ isolateFigures(each.said) }}</b><i class="all__bar" aria-hidden="true"><i :style="{ inlineSize: `${each.full}%` }" /></i></span>
              <span v-if="line.rest.length === 0" class="all__whole">{{ t('workforce.quality.performance.allWhole') }}</span></span>
          </summary>
          <dl><div v-for="each in line.cells" :key="each.key"><dt>{{ each.name }}</dt><dd>{{ isolateFigures(each.said) }}<small v-if="each.below">{{ isolateFigures(each.below) }}</small><small v-if="each.isShort">{{ word('short') }}</small><small v-if="each.mark">{{ inLocale({ word: each.mark.en, word_ar: each.mark.ar }, 'word', locale) }}</small></dd></div></dl>
          <p v-if="line.unknown.length > 0">{{ word('unknown', { names: formatList(line.unknown, locale) }) }}</p>
          <OpenableName class="all__way" :to="toOne(line.one)">{{ word('details') }}</OpenableName>
        </details>
      </section>
    </template>
    <p v-if="!isNarrow" class="all__key"><span><i class="all__awaited" aria-hidden="true" /> {{ t('workforce.quality.performance.notYet') }}</span><span v-for="mark in marks" :key="mark.icon"><UiIcon :name="mark.icon" :size="12" /> {{ inLocale({ word: mark.en, word_ar: mark.ar }, 'word', locale) }}</span></p>
  </Tile>
</template>

<style scoped>
.all__grid { --box-inset: 0; --box-ground: none; }
.all__grid :deep(table) { inline-size: 100%; min-inline-size: 0; min-width: 0; table-layout: auto; }
.all__grid :deep(:is(th, td)) { min-inline-size: 60px; padding: var(--space-1) 0; padding-inline-end: var(--space-2); border: 0; vertical-align: middle; }
.all__grid :deep(thead th) { padding-block-end: var(--space-2); vertical-align: bottom; }
.all__grid :deep(.compare__line) { inline-size: 200px; background: none; }
.all__grid :deep(.compare__name) { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.all__grid :deep(.compare__group) { padding-block-start: var(--space-4); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.all__who { display: flex; align-items: center; gap: var(--space-3); }
.all__who > span { display: grid; }
.all__who :deep(a), .all__who bdi { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.all small { display: block; font-size: var(--type-0); color: var(--text-3); }
.all__bar { display: block; overflow: hidden; block-size: 8px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--sky-hue) 24%, transparent); }
.all__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--sky-hue); }
.is-unwanted .all__bar { background: color-mix(in srgb, var(--amber-hue) 24%, transparent); }
.is-unwanted .all__bar i { background: var(--amber-hue); }
.all__said { display: inline-flex; font-size: var(--type-1); white-space: nowrap; align-items: center; gap: var(--space-1); margin-block-start: var(--space-1); font-weight: var(--weight-figure); color: var(--text); }
.is-hoped .all__said { font-weight: var(--weight-text); color: var(--text-3); }
.is-hoped .all__bar { opacity: 0.45; }
.all__awaited { position: relative; display: inline-block; inline-size: 8px; block-size: 8px; border: 1px dashed var(--text-3); border-radius: var(--corner-pill); }
.all__own { display: block; margin-block-start: var(--space-1); color: var(--text-3); }
.all__own > span { display: block; color: var(--text-2); }
.all__own b { color: var(--text); }
.all__key span { display: inline-flex; align-items: center; gap: var(--space-1); }
.all__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-4) 0 0; font-size: var(--type-1); color: var(--text-3); }
.all h3 { margin: var(--space-4) 0 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.all summary { display: grid; grid-template-columns: auto auto minmax(0, 1fr); align-items: center; gap: var(--space-3); min-block-size: 64px; padding-block: var(--space-2); cursor: pointer; list-style: none; }
.all details + details { border-block-start: 1px solid var(--line); }
.all__line { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.all__line > b { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.all__less { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-2); }
.all__less b { color: var(--text); }
.all__less .all__bar { grid-column: 1 / -1; }
.all__whole { color: var(--text-3); }
.all dl { display: grid; gap: var(--space-2); margin: 0 0 var(--space-3); }
.all dl div { display: flex; justify-content: space-between; gap: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.all dd { margin: 0; text-align: end; color: var(--text); }
.all details p { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.all__way { display: inline-flex; align-items: center; min-block-size: 44px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
</style>
