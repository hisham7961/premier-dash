<script setup>
/*
 * The law of a place, subject by subject, with the rules it consists of beside it: what each subject has come to on the left, and of the
 * one that is open the version, the texts it rests on, when they were last compared, and every rule in force with what it says.
 *
 * Two versions of a rule that claim the same day stand above all of them, and neither is called the law.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import ListAndReading from '../../layout/ListAndReading.vue';
import NothingYet from '../NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import RuleLines from './RuleLines.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StatusChip from '../../StatusChip.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { amidLine, asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { lastRead, SUBJECT_TONES, versionLine } from '../../../lib/legalLaw.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    placeId: { type: [String, Number], required: true },
    /** Rows of the coverage of the place that somebody has begun on. */
    subjects: { type: Array, required: true },
    /** The day the rules are read on, or today. */
    on: { type: String, default: null },
    /** What the place lies in, whose law reaches it too. */
    above: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, tn, locale: locale.value }));
const chosen = useInAddress('subject');
const found = useCompanyResource((signal) => api.inForce(props.placeId, props.on ? { on: props.on } : {}, signal), () => `${props.placeId}|${props.on}`);
const governing = computed(() => found.data.value?.data.governing ?? []);
const contested = computed(() => (found.data.value?.data.ambiguous ?? []).flatMap(({ versions }) => versions));

/** What waits for somebody first, then what is no longer or not yet the law, then the rest as they are arranged. */
const rankOf = (subject) => (subject.waiting ? 0 : subject.standing.code === 'in_force' ? 2 : 1);
const rows = computed(() => {
    const packs = new Set(props.subjects.map(({ pack_id: pack }) => pack));
    const others = governing.value.filter(({ rule }) => !packs.has(rule.country_pack_id));
    const all = props.subjects.toSorted((a, b) => rankOf(a) - rankOf(b)).map((one) => ({ ...one, key: one.topic, title: said(one.name, locale.value), inForce: governing.value.filter(({ rule }) => rule.country_pack_id === one.pack_id) }));

    return others.length > 0 ? [...all, { key: 'others', title: t('legal.place.otherRules'), inForce: others, isRest: true }] : all;
});
const heldOf = (row) => row.rules.filter((one) => one.status === 'active').reduce((sum, one) => sum + one.count, 0);
/** So many dots stand in the row of a subject; more are only counted. */
const ROW = 6;
/** Its rules are in force and nothing else is to be said of them: the figure says it. */
const isPlain = (row) => row.standing.code === 'in_force' && row.rules.every(({ status }) => status === 'active');
/** "3 in force, 1 draft". */
const rulesOf = (row) => formatList(row.rules.map((one) => t('legal.place.rulesOf', { n: formatNumber(one.count, { locale: locale.value }), standing: amidLine(said(one, locale.value)) })), locale.value);
const addressOf = (row) => ({ name: 'legal.pack', params: { pack: row.pack_id }, query: row.waiting ? { version: row.waiting.version_id } : {} });
/** The texts behind it by name, each once however many of its passages were taken. */
const textsOf = (row) => [...new Map(row.sources.map((one) => [asWritten(inLocale(one, 'name', locale.value)), one])).entries()].map(([name, one]) => ({ name, to: { name: 'legal.source', params: { source: one.id } } }));
const notesOf = (row) => [
    row.test_only && t('legal.law.invented'),
    row.waiting && t('legal.place.waiting', { name: asWritten(row.waiting.version_label), standing: said(row.waiting.standing, locale.value) }),
    row.proposed_by_a_model > 0 && tn('legal.place.byModel', row.proposed_by_a_model),
    lastRead(row, words.value),
].filter(Boolean);
const day = computed(() => (props.on ? t('legal.place.onDay', { date: formatDate(props.on, locale.value) }) : null));
</script>

<template>
  <Sheet v-if="contested.length > 0" class="contested" :title="t('legal.law.contested')"><SheetPart><RuleLines :rules="contested" /></SheetPart></Sheet>
  <ListAndReading v-if="rows.length > 0" v-model:chosen="chosen" :items="rows" :key-of="(row) => row.key" :label="t('legal.place.bySubject')" :name-of="(row) => row.title">
    <template #item="{ item }">
      <span class="one">
        <b class="one__name">{{ item.title }}</b>
        <template v-if="!item.isRest">
          <DotCount v-if="heldOf(item) > 0 && heldOf(item) <= ROW" class="one__dots" :count="heldOf(item)" :lines="1" />
          <b class="one__held num" aria-hidden="true">{{ heldOf(item) > 0 ? formatNumber(heldOf(item), { locale }) : '' }}</b>
          <StatusChip v-if="item.standing.code !== 'in_force'" :tone="SUBJECT_TONES[item.standing.code] ?? 'neutral'" :label="said(item.standing, locale)" />
          <span :class="isPlain(item) ? 'sr-only' : 'one__says'">{{ item.rules.length > 0 ? isolateFigures(rulesOf(item)) : t('legal.place.noRules') }}</span>
          <span v-if="item.waiting" class="one__says one__says--waits">{{ t('legal.place.waiting', { name: asWritten(item.waiting.version_label), standing: said(item.waiting.standing, locale) }) }}</span>
        </template>
      </span>
    </template>
    <template #reading="{ item }">
      <Sheet :title="item.title" :period="day" :notes="item.isRest ? [] : notesOf(item)">
        <template v-if="!item.isRest" #acts><OpenableName class="opens" :to="addressOf(item)">{{ item.version_label ? isolateFigures(versionLine(item, words)) : t('legal.law.version') }}</OpenableName></template>
        <SheetPart><ResourceState :resource="found" :rows="4">
          <RuleLines v-if="item.inForce.length > 0" :rules="item.inForce" />
          <NothingYet v-else :text="t(on ? 'legal.place.noRuleThen' : 'legal.place.noRuleNow')" />
        </ResourceState></SheetPart>
        <template v-if="!item.isRest && item.sources.length > 0" #foot>
          <p class="texts"><span>{{ t('legal.place.behind') }}</span><OpenableName v-for="text in textsOf(item)" :key="text.name" :to="text.to"><bdi>{{ text.name }}</bdi></OpenableName></p>
        </template>
      </Sheet>
      <p v-if="above.length > 0" class="above">
        {{ t('legal.place.alsoAbove') }}
        <template v-for="(one, index) in above" :key="one.id">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : ' ' }}<OpenableName :to="{ name: 'legal.jurisdiction', params: { place: one.id } }"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></template>
      </p>
    </template>
  </ListAndReading>
</template>

<style scoped>
.contested { margin-block-end: var(--space-2); }
.one { display: grid; grid-template-columns: minmax(0, 1fr) auto 24px; align-items: center; gap: var(--space-1) var(--space-3); inline-size: 100%; text-align: start; }
.one__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.one__dots { inline-size: 108px; }
/* The figure and the dots stand in columns of their own, whichever of them a row has. */
.one__held { grid-column: 3; grid-row: 1; font-weight: var(--weight-name); text-align: end; }
.one__dots { grid-column: 2; grid-row: 1; }
.one > :deep(.chip) { justify-self: start; grid-column: 1 / -1; }
.one__says { grid-column: 1 / -1; font-size: var(--type-1); color: inherit; opacity: .78; }
.opens { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.texts, .above { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.texts a, .above a { font-weight: var(--weight-name); color: var(--text); }
.above { margin-block-start: var(--space-3); padding-inline: var(--space-4); }
</style>
