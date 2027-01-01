<script setup>
/* What is known, part by part with who says so; what waits for somebody beside it; and what the profile is enough for. */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import KnownParts from './KnownParts.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NoteMark from '../../ui/NoteMark.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** What `GET profile` answers. */
    profile: { type: Object, required: true },
});
/** The part that is read under it. */
const part = defineModel('part', { type: String, default: null });
const { t, tn, locale } = useI18n();
const know = useKnow();
const { company } = useStrategyView();

const n = (value) => formatNumber(value, { locale: locale.value });
const word = (key, more) => t(`strategy.know.standing.${key}`, more);
const how = computed(() => props.profile.how);

const lines = computed(() => {
    const { version, changes_since: since, company: whose } = props.profile;
    const books = company.value?.books?.length ?? 0;

    return [
        version ? word('version', { n: n(version.version), day: formatDate(version.made_at, locale.value), name: asWritten(version.made_by?.name ?? word('nobody')) }) : word('noVersion'),
        whose.is_planned ? word('planned') : books === 0 ? word('noBooks') : tn('strategy.know.standing.books', books, { n: n(books) }),
        since.hidden > 0 ? word('hidden') : null,
        how.value.old.length > 0 ? tn('strategy.know.standing.old', how.value.old.length, { n: n(how.value.old.length) }) : null,
    ].filter(Boolean);
});

const WAYS = [
    ['conflicts', '/strategy/knowledge?tab=waiting&state=conflicts'], ['facts', '/strategy/knowledge?tab=waiting&state=proposed'], ['brands', '/strategy/brands?state=proposed'],
    ['offers', '/strategy/brands?tab=offers&state=proposed'], ['assets', '/strategy/assets?state=proposed'],
];
const waiting = computed(() => [
    ...WAYS.filter(([key]) => how.value.waiting[key] > 0).map(([key, to]) => ({ key, to, count: how.value.waiting[key] })),
    ...(props.profile.changes_since.count > 0 ? [{ key: 'version', to: '/strategy/knowledge?tab=version', count: props.profile.changes_since.count }] : []),
].map((one) => ({ key: one.key, kind: word('waiting'), line: word(`why.${one.key}`), said: isolateFigures(tn(`strategy.know.standing.waits.${one.key}`, one.count, { n: n(one.count) })), to: one.to })));

/** What a statement stands on: the records, the word of the company, a public page, or a conclusion; where sources disagree or nobody knows it is open. */
const BLOCKS = { verified_internal: 'proven', owner_stated: 'said', observed_public: 'found', inferred: 'guess', estimated: 'guess', conflicting: 'open', unknown: 'open' };
const parts = computed(() => know.optionsOf('sections').filter(({ value }) => !props.profile.withheld.includes(value)).map(({ value, label }) => {
    const said = props.profile.sections[value] ?? [];

    return { key: value, name: label, held: n(said.length), says: said.length === 0 ? t(`strategy.know.sections.${how.value.sections.find(({ section }) => section === value)?.may_be_none ? 'mayBeNone' : 'missing'}`) : (how.value.sections.find(({ section }) => section === value)?.open ?? []).map((kind) => t(`strategy.know.sections.open.${kind}`)).join(' '), blocks: said.map(({ standing }) => BLOCKS[standing]).sort() };
}).sort((one, other) => (other.blocks.length > 0) - (one.blocks.length > 0)));
/** The parts this reader may not open are no parts that stand empty: they are named, and that they are closed. */
const closed = computed(() => { const names = know.optionsOf('sections').filter(({ value }) => props.profile.withheld.includes(value)).map(({ label }) => label); return names.length === 0 ? null : `${formatList(names, locale.value)}: ${t('strategy.know.sections.withheld')}`; });
const legend = computed(() => ['proven', 'said', 'found', 'guess', 'open'].filter((key) => parts.value.some(({ blocks }) => blocks.includes(key))).map((key) => ({ key, name: word(`blocks.${key}`) })));

const ready = computed(() => how.value.ready_for.map((one) => ({
    key: one.purpose, name: know.nameOf('purposes', one.purpose), state: one.state, says: word(`ready.${one.state}`), gaps: sentencesOf(one.gaps, locale.value),
})));
const doubles = computed(() => props.profile.doubles.map(({ by, number, ids }) => ({
    key: `${by}-${number}`, name: word(`double.${by}`, { number: asWritten(number) }), about: [word('doubleNote')], ids,
})));
</script>

<template>
  <Gripping form="step" :rows="[214, 200]" :wide="8">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('title')" :wide="12" :grips="grips">
        <p class="share"><b class="num">{{ shareOf(how.percent, locale) }}</b><span>{{ isolateFigures(word('parts', { there: n(how.sections_there), of: n(how.sections_asked) })) }}</span></p>
        <KnownParts v-model="part" :parts="parts" :legend="legend" :label="word('title')" />
        <template #foot><p class="lines">{{ isolateFigures(lines.join(' ')) }}</p><p v-if="closed" class="lines">{{ closed }}</p></template>
      </Tile>
    </template>
    <template #beside="{ grips }"><NeedsYou :title="word('waiting')" :items="waiting" :nothing="word('nothingWaits')" :grips="grips"><template #first="{ item }"><OpenableLink class="first" :to="item.to">{{ item.said }}</OpenableLink><small class="first__why">{{ item.line }}</small><ul v-if="waiting.length > 1" class="then"><li v-for="one in waiting.slice(1)" :key="one.key"><OpenableLink :to="one.to">{{ one.said }}</OpenableLink><small>{{ one.line }}</small></li></ul></template></NeedsYou></template>
    <Tile :title="word('readyFor')" :wide="12">
      <ul class="ready"><li v-for="one in ready" :key="one.key" :class="`is-${one.state}`"><i aria-hidden="true" /><span><b>{{ one.name }}</b> <small v-if="one.gaps.length === 0" :class="{ 'sr-only': one.state === 'ready' }">{{ one.says }}</small></span><NoteMark v-if="one.gaps.length > 0" :title="one.says"><p v-for="gap in one.gaps" :key="gap">{{ isolateFigures(gap) }}</p></NoteMark></li></ul>
    </Tile>
  </Gripping>

  <PageSection v-if="doubles.length > 0" :title="word('doubles')">
    <RowList :rows="doubles">
      <template #within="{ row }"><p class="ways"><router-link v-for="(id, index) in row.ids" :key="id" :to="`/strategy/brands?tab=offers&offer=${id}`">{{ word('doubleOpen', { n: n(index + 1) }) }}</router-link></p></template>
    </RowList>
  </PageSection>
</template>

<style scoped>
.share { display: flex; align-items: baseline; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.share b { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.lines { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.first { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.first:hover { text-decoration: underline; }
.first__why { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.then { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.then a { display: block; color: inherit; font-size: var(--type-2); font-weight: var(--weight-word); text-decoration: none; }
.then a:hover { text-decoration: underline; }
.then small { font-size: inherit; }
.ready { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.ready li { display: grid; grid-template-columns: 20px minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); min-block-size: 32px; }
.ready i { inline-size: 20px; block-size: 20px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.ready .is-exploratory i { background: linear-gradient(90deg, var(--amber-hue) 50%, transparent 50%); box-shadow: inset 0 0 0 2.5px var(--amber-hue); }
.ready .is-missing i { background: none; box-shadow: inset 0 0 0 2.5px var(--rest-lit); }
.ready b { font-size: var(--type-2); font-weight: var(--weight-word); }
.ready small { font-size: var(--type-1); color: var(--text-3); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.ways a { color: var(--text); }
</style>
