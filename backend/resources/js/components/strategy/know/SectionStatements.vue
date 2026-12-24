<script setup>
/*
 * The profile part by part, as it was made: what each says and what that rests on. The parts nothing is
 * said in are named together at the end, so that nobody has to scroll past empty boxes to find them.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import StatementList from '../StatementList.vue';
import UiButton from '../../UiButton.vue';
import { REGISTERS, WRITTEN } from '../../../lib/strategy/know.js';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatFacts, formatNumber } from '../../../lib/format.js';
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

const empty = computed(() => all.value.filter(({ value }) => (props.sections[value] ?? []).length === 0).map(({ value: section, label }) => {
    const mayBeNone = props.how?.find((one) => one.section === section)?.may_be_none;

    return { key: section, name: label, to: REGISTERS[section]?.page ?? null, about: [props.withheld.includes(section) ? word('withheld') : mayBeNone ? word('mayBeNone') : word('missing')] };
}));

const evidenceAt = (section) => (row) => `/profile/evidence?${new URLSearchParams({
    section, key: row.statement.key, ...(row.statement.market ? { market: row.statement.market } : {}), ...(props.version ? { version: props.version } : {}),
})}`;
const counted = (rows) => tn('strategy.know.sections.count', rows.length, { n: formatNumber(rows.length, { locale: locale.value }) });
</script>

<template>
  <PageSection v-for="part in parts" :key="part.section" :title="part.label" :subtitle="[counted(part.rows), ...part.open].join(' ')">
    <template v-if="may" #actions>
      <UiButton v-if="WRITTEN.includes(part.section)" size="sm" @click="$emit('add', part.section)">{{ word('add') }}</UiButton>
      <router-link v-else class="way" :to="REGISTERS[part.section].page">{{ word('toRegister') }}</router-link>
    </template>
    <FirstFew v-slot="{ rows }" :rows="part.rows" :most="6">
      <StatementList :rows="rows" :evidence-at="evidenceAt(part.section)">
        <template v-if="may && WRITTEN.includes(part.section)" #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="word('openOf', { what: row.title })" @click="$emit('find', { section: part.section, key: row.statement.key, market: row.statement.market })">{{ word('change') }}</UiButton></template>
      </StatementList>
    </FirstFew>
  </PageSection>
  <PageSection v-if="empty.length > 0" :title="word('emptyTitle')">
    <RowList :rows="empty">
      <template v-if="may" #acts="{ row }"><UiButton v-if="WRITTEN.includes(row.key) && !withheld.includes(row.key)" size="sm" :aria-label="word('addTo', { section: row.name })" @click="$emit('add', row.key)">{{ word('add') }}</UiButton></template>
    </RowList>
  </PageSection>
</template>

<style scoped>
.way { font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
