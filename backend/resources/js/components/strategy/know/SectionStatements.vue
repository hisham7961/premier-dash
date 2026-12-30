<script setup>
/*
 * The profile part by part, as it was made: what each says and what that rests on. Where they say
 * much, a part is opened by whoever wants to read it, and all of them stand under one another on one screen. The parts nothing
 * is said in are named together at the end. Where a drawing over it names the parts (`chosen`), only the part that was pressed there is read.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import StatementList from '../StatementList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { countryName, languageName } from '../../../lib/countries.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatFacts, formatNumber } from '../../../lib/format.js';
import { REGISTERS, WRITTEN } from '../../../lib/strategy/know.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({
    /** `{ markets: [statement…] }`, only the parts that say something. */
    sections: { type: Object, required: true },
    withheld: { type: Array, default: () => [] },
    /** What `how.sections` says of each part, or null for an earlier version. */
    how: { type: Array, default: null },
    /** The number of an earlier version, whose evidence is asked for. */
    version: { type: Number, default: null },
    may: { type: Boolean, default: false },
    /** `how.gaps`: what is open in a part, in the words of the server. */
    gaps: { type: Array, default: () => [] },
    /** The one part to read. */
    chosen: { type: String, default: null },
});
defineEmits(['add', 'find']);
const { t, tn, locale } = useI18n();
const know = useKnow();

const word = (key, more) => t(`strategy.know.sections.${key}`, more);
const openIn = (section) => props.how?.find((one) => one.section === section)?.open ?? [];
const all = computed(() => know.optionsOf('sections'));

const parts = computed(() => all.value.filter(({ value }) => (props.sections[value] ?? []).length > 0).map(({ value: section, label }) => ({
    section,
    label,
    open: openIn(section).map((kind) => word(`open.${kind}`)),
    rows: props.sections[section].map((one) => {
        const words = know.wordsOf({ ...one, section });

        return {
            key: `${one.key}|${one.market ?? ''}`, statement: one, title: words.title,
            note: formatFacts([...words.notes, one.market ? countryName(one.market, locale.value) : null, one.language ? languageName(one.language, locale.value) : null, one.is_public ? word('isPublic') : null], locale.value),
            says: { text: words.text, standing: one.standing, as_of: one.on, evidence: one.evidence_ids.length > 0 },
        };
    }),
})));

/** So few statements that they can be read as they stand. */
const FEW = 12;
const isShort = computed(() => parts.value.reduce((sum, { rows }) => sum + rows.length, 0) <= FEW);

const empty = computed(() => all.value.filter(({ value }) => (props.sections[value] ?? []).length === 0).map(({ value: section, label }) => {
    const mayBeNone = props.how?.find((one) => one.section === section)?.may_be_none;

    return { key: section, name: label, to: REGISTERS[section]?.page ?? null, about: props.withheld.includes(section) ? word('withheld') : mayBeNone ? word('mayBeNone') : word('missing') };
}));

const read = computed(() => parts.value.find(({ section }) => section === props.chosen) ?? null);
const bare = computed(() => empty.value.find(({ key }) => key === props.chosen) ?? null);
/** What is open in it, by the sentence of the server where it has one. */
const open = computed(() => { const said = props.gaps.filter(({ section, kind }) => section === props.chosen && kind !== 'missing'); return said.length > 0 ? said.map((one) => inLocale(one.said, 'text', locale.value)) : read.value?.open ?? []; });
const mayAdd = (section) => props.may && WRITTEN.includes(section) && !props.withheld.includes(section);

const evidenceAt = (section) => (row) => `/profile/evidence?${new URLSearchParams({
    section, key: row.statement.key, ...(row.statement.market ? { market: row.statement.market } : {}), ...(props.version ? { version: props.version } : {}),
})}`;
const counted = (rows) => tn('strategy.know.sections.count', rows.length, { n: formatNumber(rows.length, { locale: locale.value }) });
</script>

<template>
  <Tile v-if="chosen" :title="(read ?? bare)?.label ?? bare?.name ?? word('title')" :wide="12" class="reading" aria-live="polite">
    <template #acts>
      <UiButton v-if="mayAdd(chosen)" size="sm" :aria-label="word('addTo', { section: read?.label ?? bare?.name })" @click="$emit('add', chosen)">{{ word('add') }}</UiButton>
      <OpenableLink v-else-if="REGISTERS[chosen]?.page" class="way" :to="REGISTERS[chosen].page">{{ word('toRegister') }}</OpenableLink>
    </template>
    <template v-if="read">
      <p v-if="open.length > 0" class="open">{{ open.join(' ') }}</p>
      <FirstFew :key="chosen" v-slot="{ rows }" :rows="read.rows" :most="6">
        <StatementList :rows="rows" :evidence-at="evidenceAt(chosen)">
          <template v-if="may && WRITTEN.includes(chosen)" #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="word('openOf', { what: row.title })" @click="$emit('find', { section: chosen, key: row.statement.key, market: row.statement.market })">{{ word('change') }}</UiButton></template>
        </StatementList>
      </FirstFew>
    </template>
    <p v-else-if="bare" class="open">{{ bare.about }}</p>
  </Tile>
  <template v-else>
    <PageSection v-if="parts.length > 0" :title="word('title')">
     <div class="parts">
     <FoldedPart v-for="part in parts" :key="part.section" :open="isShort" :label="part.label" :says="[counted(part.rows), ...part.open].join(' ')">
      <p v-if="may" class="acts">
        <UiButton v-if="WRITTEN.includes(part.section)" size="sm" @click="$emit('add', part.section)">{{ word('add') }}</UiButton>
        <router-link v-else class="way" :to="REGISTERS[part.section].page">{{ word('toRegister') }}</router-link>
      </p>
      <FirstFew v-slot="{ rows }" :rows="part.rows" :most="6">
        <StatementList :rows="rows" :evidence-at="evidenceAt(part.section)">
          <template v-if="may && WRITTEN.includes(part.section)" #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="word('openOf', { what: row.title })" @click="$emit('find', { section: part.section, key: row.statement.key, market: row.statement.market })">{{ word('change') }}</UiButton></template>
        </StatementList>
      </FirstFew>
     </FoldedPart>
     </div>
    </PageSection>
    <PageSection v-if="empty.length > 0" :title="word('emptyTitle')">
      <ul class="empty"><li v-for="one in empty" :key="one.key">
        <span><OpenableLink v-if="one.to" :to="one.to">{{ one.name }}</OpenableLink><b v-else>{{ one.name }}</b><small v-if="one.about !== word('missing')">{{ one.about }}</small></span>
        <UiButton v-if="may && WRITTEN.includes(one.key) && !withheld.includes(one.key)" size="sm" :aria-label="word('addTo', { section: one.name })" @click="$emit('add', one.key)">{{ word('add') }}</UiButton>
      </li></ul>
    </PageSection>
  </template>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-2); }
.parts > :deep([open]) { grid-column: 1 / -1; }
.acts { display: flex; margin: 0 0 var(--space-2); }
.open { margin: 0 0 var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.reading { --box-ground: transparent; --box-inset: 0; }
.reading :deep(.statements) { border-radius: 0; }
.reading :deep(.statements ul) { grid-template-columns: repeat(auto-fill, minmax(min(100%, 18rem), 1fr)); gap: var(--space-5); }
.reading :deep(.statements li) { grid-template-columns: minmax(0, 1fr); align-content: start; }
/* What else is so of a statement stands beside its name, so that every value stands on one line with its neighbours. */
.reading :deep(.statements__head p) { flex-basis: auto; }
.reading :deep(.statements__acts .btn) { margin-inline-start: calc(-1 * var(--space-3)); }
.way { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration-line: underline; }
.empty { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.empty li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 56px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--rest) 0 1.5px, transparent 1.5px 9px); }
.empty b, .empty a { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); }
.empty small { display: block; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
</style>
