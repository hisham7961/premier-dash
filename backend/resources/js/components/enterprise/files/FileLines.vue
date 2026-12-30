<script setup>
/*
 * What one file holds, as the file itself: a stroke for each of its lines, whole where it came in, hatched where it would, and
 * an outline where it is left out or was taken back. Over them how many lines it has and which days they are of.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import FigureText from '../../ui/FigureText.vue';
import Strokes from '../../marks/Strokes.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isClean, linesOf } from '../../../lib/enterprise/files.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** The address of the source it is about, or null. */
    sourceTo: { type: [String, Object], default: null },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);

const lines = computed(() => linesOf(props.file));
const parts = computed(() => lines.value.parts.map((one) => ({ ...one, name: one.says ? word(`rows.${one.key}`) : word(one.key), figure: one.says ? formatNumber(one.n, { locale: locale.value }) : null })));
const beside = computed(() => lines.value.beside.map((one) => ({ ...one, name: word(`rows.${one.key}`), figure: formatNumber(one.n, { locale: locale.value }) })));
const isUnread = computed(() => lines.value.read === null);
const days = computed(() => { const { from, to } = props.file; return from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value); });
const facts = computed(() => {
    const { source, format, account, looked, state } = props.file;

    return [
        { key: 'about', label: word('about'), value: source?.name, to: props.sourceTo },
        { key: 'account', label: word('account'), value: account },
        { key: 'format', label: word('format'), value: named(format) },
        // Whoever brought it stands at the head of its course, where that is drawn beside it.
        { key: 'brought', label: word('brought'), value: ['taken', 'stopped', 'taking', 'undoing', 'undone', 'let_go'].includes(state.key) || isClean(props.file) || !looked ? null : inOneLine([looked.by, formatDateTime(looked.at, locale.value)], locale.value), sentence: true },
    ];
});
</script>

<template>
  <Tile rank="lead" :title="named(file.kind) ?? word('holds')" :wide="12" :grips="grips">
    <div class="holds">
      <div class="holds__what">
        <p v-if="isUnread" class="holds__word" :class="{ 'holds__word--long': !file.may_read }">{{ word(file.may_read ? 'unread' : 'notYours') }}</p>
        <p v-else class="holds__n"><FigureText :value="lines.read" kind="count" /><span>{{ word('rows.read') }}</span></p>
        <p v-if="days" class="holds__days"><bdi>{{ days }}</bdi></p>
        <p v-if="!file.may_read && !isUnread" class="holds__held">{{ word('notYours') }}</p>
      </div>
      <FactList class="holds__facts" :facts="facts" />
    </div>
    <Strokes :parts="parts" :beside="beside" :each-says="(n) => word('stroke', { n: formatNumber(n, { locale }) })" />
  </Tile>
</template>

<style scoped>
.holds { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.holds p { margin: 0; }
.holds__what { display: grid; gap: var(--space-2); }
.holds__n { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.holds__n span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.holds__days { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.holds__word { max-inline-size: 18ch; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.holds p.holds__word--long { max-inline-size: 26ch; font-size: var(--type-4); }
.holds__held { max-inline-size: 36ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.holds__facts { flex: 0 1 21rem; }
/* On a phone the lines come before what is told of the file. */
@media (max-width: 640px) { .holds { display: contents; } .holds__facts { flex: none; order: 1; margin-block-start: var(--space-5); } }
</style>
