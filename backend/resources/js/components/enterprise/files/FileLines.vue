<script setup>
/*
 * What one file holds, as the file itself: a stroke for each of its lines, whole where it came in, hatched where it would, and
 * an outline where it is left out or was taken back. Over them how many lines it has and which days they are of, under them what
 * became of how many. A long file has a stroke for several lines, and says for how many.
 */
import { computed, ref } from 'vue';
import FactList from '../../legal/FactList.vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { fillOf } from '../../charts/looks.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isClean, linesOf } from '../../../lib/enterprise/files.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** The address of the source it is about, or null. */
    sourceTo: { type: [String, Object], default: null },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);

const host = ref(null);
const width = useWidth(host, 800);
const near = ref(null);
const lines = computed(() => linesOf(props.file));
const all = computed(() => lines.value.parts.reduce((sum, { n }) => sum + n, 0));
/** How many lines one stroke stands for: as few as leave each at least nine wide. */
const each = computed(() => { const most = Math.max(12, Math.floor(width.value / 9)); for (let ten = 1; ; ten *= 10) for (const one of [1, 2, 5]) if (all.value / (one * ten) <= most) return one * ten; });
const strokes = computed(() => {
    const found = lines.value.parts.flatMap((part) => Array.from({ length: Math.max(1, Math.round(part.n / each.value)) }, () => part));
    const pitch = 100 / found.length, wide = pitch * (found.length > 24 ? 0.62 : 0.86);

    return found.map((part, i) => ({ i, part, x: locale.value === 'ar' ? 100 - i * pitch - wide : i * pitch, wide }));
});
const isUnread = computed(() => lines.value.read === null);
const days = computed(() => { const { from, to } = props.file; return from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value); });
const told = computed(() => [...lines.value.parts, ...lines.value.beside]);
const facts = computed(() => {
    const { source, format, account, looked, state } = props.file;

    return [
        { key: 'about', label: word('about'), value: source?.name, to: props.sourceTo },
        { key: 'account', label: word('account'), value: account },
        { key: 'format', label: word('format'), value: named(format) },
        // Whoever brought it stands at the head of its course, where that is drawn beside it.
        { key: 'brought', label: word('brought'), value: ['taken', 'stopped', 'taking', 'undoing', 'undone', 'let_go'].includes(state.key) || isClean(props.file) || !looked ? null : inOneLine([looked.by, formatDateTime(looked.at, locale.value)], locale.value) },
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
    <div ref="host" class="strokes">
      <svg width="100%" height="100%" aria-hidden="true" @pointerleave="near = null">
        <rect v-if="strokes.length === 0" width="100%" height="100%" rx="16" fill="url(#hatch-plain)" />
        <g v-for="one in strokes" :key="one.i" :class="[`hue-${one.part.hue}`, { steps: near && near !== one.part.key }]" @pointerenter="near = one.part.key">
          <rect :x="`${one.x}%`" y="0" :width="`${one.wide}%`" height="100%" :rx="strokes.length > 24 ? 4 : 12" :class="`is-${one.part.look}`" :fill="one.part.look === 'open' ? fillOf('hatch', one.part.hue) : null" />
        </g>
      </svg>
    </div>
    <dl v-if="told.length > 0" class="key">
      <div v-for="one in told" :key="one.key" :class="[`hue-${one.hue ?? 'graphite'}`, { steps: near && near !== one.key }]" @pointerenter="near = one.key" @pointerleave="near = null">
        <dt><svg v-if="one.look" width="12" height="16" aria-hidden="true"><rect x="1" y="1" width="10" height="14" rx="3" :class="`is-${one.look}`" :fill="one.look === 'open' ? fillOf('hatch', one.hue) : null" /></svg>{{ one.says === false ? word(one.key) : word(`rows.${one.key}`) }}</dt>
        <dd v-if="one.says !== false">{{ formatNumber(one.n, { locale }) }}</dd>
      </div>
    </dl>
    <p v-if="each > 1" class="each">{{ word('stroke', { n: formatNumber(each, { locale }) }) }}</p>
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
/* The file takes whatever height the decision beside it leaves. */
.strokes.strokes { flex: 1 1 112px; display: grid; min-block-size: 112px; max-block-size: 240px; margin-block-start: var(--space-6); }
.strokes svg { display: block; overflow: visible; min-block-size: 0; }
.strokes g, .key div { transition: opacity var(--time-quick); }
.steps { opacity: .4; }
rect.is-full { fill: var(--hue); }
.hue-graphite rect.is-full { fill: var(--text-3); }
rect.is-empty { fill: none; stroke: var(--hue); stroke-width: 1.5; stroke-dasharray: 4 4; }
.hue-graphite rect.is-empty { stroke: var(--text-3); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; font-size: var(--type-1); }
.key div { display: flex; align-items: center; gap: var(--space-2); }
.key dt { display: flex; align-items: center; gap: var(--space-2); color: var(--text-2); }
.key dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); font-variant-numeric: tabular-nums; }
.each { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-3); }
/* On a phone the lines come before what is told of the file. */
@media (max-width: 640px) { .holds { display: contents; } .holds__facts { flex: none; order: 1; margin-block-start: var(--space-5); } .key { display: grid; gap: var(--space-2); } .key div { justify-content: space-between; } }
</style>
