<script setup>
/*
 * Sales of these books that fall under a registration in another country, and what the law of the entity's
 * own country makes of them: in the figures above, left out of them, or in them because nobody settled it.
 *
 * The tax here and the tax there are in the money of two countries. They stand beside each other, and are
 * never added or called a fault.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureLines from './FigureLines.vue';
import OpenableLink from '../OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `sales_under_another_tax.rows` of the tax position. */
    rows: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key) => t(`legal.tax.taxedAbroad.${key}`);
const number = (n) => formatNumber(n, { locale: locale.value });

const groups = computed(() => props.rows.map((row) => ({
    key: [row.place.id, row.tax, row.treatment, row.reason, ...row.rules.map((rule) => rule.rule_version_id)].join(' '),
    place: asWritten(inLocale(row.place, 'name', locale.value)),
    label: saidIn(row.label, locale.value),
    isOpen: row.treatment === 'unsettled' || row.treatment === 'place_open',
    why: saidIn(row.why, locale.value),
    both: row.both && saidIn(row.both, locale.value),
    figures: [
        { key: 'base', label: word('base'), metric: row.base },
        { key: 'home', label: word('home'), metric: row.tax_at_home },
        row.tax_there && { key: 'there', label: word('there'), metric: row.tax_there },
    ].filter(Boolean),
    facts: [
        row.documents !== null && { key: 'documents', label: t('legal.tax.abroad.there'), value: tn('legal.tax.abroad.sales', row.documents, { n: number(row.documents) }), sentence: true },
        row.kinds?.length > 0 && {
            key: 'kinds', label: word('kinds'), sentence: true,
            value: formatList(row.kinds.map((kind) => t('legal.tax.abroad.by', { what: saidIn(kind.label, locale.value), n: number(kind.documents) })), locale.value),
        },
        ...row.rules.map((rule) => ({
            key: `rule ${rule.rule_version_id}`, label: word('rule'), value: asWritten(inLocale(rule, 'title', locale.value)),
            to: { name: 'legal.rule', params: { version: rule.rule_version_id } },
        })),
    ].filter(Boolean),
})));
/** Nothing can be put right about a sale an approved rule has settled. */
const isOpen = computed(() => groups.value.some((group) => group.isOpen));
</script>

<template>
  <Tile :title="word('title')" :wide="6">
    <NoteLine :notes="[word('body')]" />
    <section v-for="group in groups" :key="group.key" class="group">
      <header class="group__head"><h3><bdi>{{ group.place }}</bdi></h3><StatusChip :tone="group.isOpen ? 'warning' : 'neutral'" :label="group.label" /></header>
      <FigureLines :figures="group.figures" />
      <p class="group__why">{{ isolateFigures(group.why) }}</p>
      <p v-if="group.both" class="group__why">{{ group.both }}</p>
      <FactList :facts="group.facts" />
    </section>
    <template v-if="isOpen" #foot>
      <p class="ways">
        <OpenableLink :to="{ name: 'legal.cross-border' }">{{ word('assessments') }}</OpenableLink>
        <OpenableLink :to="{ name: 'legal.rules' }">{{ word('rules') }}</OpenableLink>
      </p>
    </template>
  </Tile>
</template>

<style scoped>
.group { display: grid; gap: var(--space-3); margin-block-start: var(--space-4); }
.group + .group { margin-block-start: var(--space-6); }
.group__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); }
.group h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.group__why { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.ways a { color: var(--text); }
</style>
