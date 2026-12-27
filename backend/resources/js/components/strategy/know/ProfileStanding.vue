<script setup>
/* How complete and how fresh the profile is, what waits for somebody, and what it is enough for. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LeadFigure from '../../LeadFigure.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** What `GET profile` answers. */
    profile: { type: Object, required: true },
});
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
].map((one) => ({ ...one, name: tn(`strategy.know.standing.waits.${one.key}`, one.count, { n: n(one.count) }), about: [{ text: word(`why.${one.key}`), tone: one.key === 'conflicts' ? 'danger' : null }] })));

const TONES = { ready: 'positive', exploratory: 'warning', missing: 'danger' };
const ready = computed(() => how.value.ready_for.map((one) => ({
    key: one.purpose, name: know.nameOf('purposes', one.purpose), state: word(`ready.${one.state}`), tone: TONES[one.state], about: sentencesOf(one.gaps, locale.value),
})));
const doubles = computed(() => props.profile.doubles.map(({ by, number, ids }) => ({
    key: `${by}-${number}`, name: word(`double.${by}`, { number: asWritten(number) }), about: [word('doubleNote')], ids,
})));
/** A part with nothing in it is listed with the parts. Here stands what is wrong with what is written. */
const gaps = computed(() => how.value.gaps.filter(({ kind }) => kind !== 'missing'));
</script>

<template>
  <LeadFigure :label="word('title')" :statement="shareOf(how.percent, locale)">
    <template #answer><p class="parts">{{ isolateFigures(word('parts', { there: n(how.sections_there), of: n(how.sections_asked) })) }}</p></template>
    <ul class="lines"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
  </LeadFigure>

  <PageSection :title="word('waiting')">
    <RowList v-if="waiting.length > 0" :rows="waiting" />
    <p v-else class="none">{{ word('nothingWaits') }}</p>
  </PageSection>

  <PageSection v-if="doubles.length > 0" :title="word('doubles')">
    <RowList :rows="doubles">
      <template #within="{ row }"><p class="ways"><router-link v-for="(id, index) in row.ids" :key="id" :to="`/strategy/brands?tab=offers&offer=${id}`">{{ word('doubleOpen', { n: n(index + 1) }) }}</router-link></p></template>
    </RowList>
  </PageSection>

  <PageSection v-if="gaps.length > 0" :title="t('strategy.parts.gaps')"><SaidLines :said="gaps" /></PageSection>
  <FoldedPart :label="word('readyFor')"><RowList :rows="ready" /></FoldedPart>
</template>

<style scoped>
.parts, .none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); }
.ways a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
