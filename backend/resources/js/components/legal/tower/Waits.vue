<script setup>
/*
 * What wants somebody anywhere among the companies, all of one kind on one block of colour: what is past its day, or what waits and
 * comes soon. Each line is the server's own sentence and leads to what it counted. Where all of it is one company's, that is said once.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';

const props = defineProps({
    title: { type: String, required: true },
    hue: { type: String, required: true },
    /** Rows of the `attention` block of the answer. */
    rows: { type: Array, required: true },
});

/** More of one thing than this are no longer told apart as dots; the sentence says how many. */
const MOST = 100;
const { locale } = useI18n();
const opens = useOpenable();
const named = computed(() => props.rows.flatMap(({ companies }) => companies));
/** The one company all of the lines are about, or null: then each line names its own. */
const one = computed(() => (named.value.length > 0 && props.rows.every(({ companies }) => companies.length === 1) && new Set(named.value.map(({ id }) => id)).size === 1 ? inLocale(named.value[0], 'name', locale.value) : null));
/** So few of everything that each can be drawn large. */
const FEW = 12;
const isFew = computed(() => props.rows.every(({ count }) => Number(count ?? 0) <= FEW));
/** Beside each other so that no line is left alone under a full row. */
const across = computed(() => (props.rows.length <= 3 ? props.rows.length : props.rows.length === 4 ? 2 : 3));
const lines = computed(() => props.rows.map((row) => ({
    key: row.key, count: Number(row.count ?? 0), says: isolateFigures(said(row.said, locale.value)), about: row.about ? isolateFigures(said(row.about, locale.value)) : null, to: opens(row.link),
    companies: one.value !== null ? [] : row.companies.map((company) => ({ id: company.id, to: opens(company.link), name: inLocale(company, 'name', locale.value), count: row.companies.length > 1 ? formatNumber(company.count, { locale: locale.value }) : null })),
})));
</script>

<template>
  <Tile :title="title" :hue="hue" class="waits__tile" :class="{ 'is-few': isFew }">
    <p v-if="one" class="waits__one"><bdi>{{ one }}</bdi></p>
    <ul class="waits" :style="{ '--across': across }">
      <li v-for="line in lines" :key="line.key">
        <component :is="line.to ? 'router-link' : 'span'" :to="line.to ?? undefined" class="waits__says">{{ line.says }}</component>
        <span class="waits__dots" aria-hidden="true"><i v-for="n in Math.min(MOST, line.count)" :key="n" /></span>
        <span v-if="line.about" class="waits__about">{{ line.about }}</span>
        <span v-for="company in line.companies" :key="company.id" class="waits__about"><component :is="company.to ? 'router-link' : 'span'" :to="company.to ?? undefined"><bdi>{{ company.name }}</bdi></component><template v-if="company.count">{{ ' ' }}{{ company.count }}</template></span>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
/* As many lines beside each other as have room, so that the block is as tall as what it says; few things are drawn large. */
.waits__tile :deep(.tile__body) { container-type: inline-size; display: flex; flex-direction: column; }
.waits { flex: 1 1 auto; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); align-content: space-evenly; margin: 0; padding: 0; list-style: none; }
@container (min-width: 440px) { .waits { grid-template-columns: repeat(min(2, var(--across)), minmax(0, 1fr)); } }
@container (min-width: 900px) { .waits { grid-template-columns: repeat(var(--across), minmax(0, 1fr)); } }
.waits li { display: grid; align-content: start; gap: var(--space-2); }
.waits__says { color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); text-decoration: none; }
a.waits__says:hover { text-decoration: underline; text-underline-offset: 3px; }
.waits__dots { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.waits__dots i { inline-size: 8px; block-size: 8px; border-radius: var(--corner-pill); background: var(--text); }
.is-few .waits__says { font-size: var(--type-2); }
.is-few .waits__dots i { inline-size: 18px; block-size: 18px; }
.waits__one, .waits__about { margin: 0; color: var(--text-2); font-size: var(--type-0); line-height: var(--leading-body); }
.waits__one { margin-block-end: var(--space-3); }
.waits__about a { color: inherit; }
</style>
