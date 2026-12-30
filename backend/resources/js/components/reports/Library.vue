<script setup>
/*
 * The reports before one is chosen: a library. Every report is a volume on the shelf of its matter, one that nothing here can answer
 * yet is hatched, and the one under the pointer says its name; under the shelves the same reports stand by name. What was set up and
 * kept stands before them. Whoever knows the name types it: the shelves keep what carries those words, in either language, and
 * the volumes of the rest step back. Under a finger a volume is too thin to point at, so there the shelf is a picture of how
 * much there is and the names are what is pressed; there each matter is one row with how many reports it has, and opens. What nothing
 * here can answer yet stands last on its shelf, and that it cannot is said once over it.
 */
import { computed, ref } from 'vue';
import Piece from '../layout/Piece.vue';
import UiIcon from '../UiIcon.vue';
import NoteLine from '../ui/NoteLine.vue';
import UiInput from '../UiInput.vue';
import { useNarrow } from '../../composables/useNarrow.js';
import { groupsOf } from '../../lib/reportShelf.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    categories: { type: Array, required: true },
    saved: { type: Array, default: () => [] },
    /** What a setup says under its name. */
    saysOf: { type: Function, required: true },
});
const emit = defineEmits(['open', 'open-saved', 'remove-saved']);
const { t, locale } = useI18n();
const inLocale = (one, key) => (locale.value === 'ar' ? one[`${key}_ar`] : one[key]) ?? one.id;

/** Neighbours on the shelves are never of one hue; whatever is about the law has its two grounds. */
const HUES = { company: 'graphite', sales: 'violet', finance: 'azure', subscriptions: 'orchid', tax: 'petrol', returns: 'sky', legal: 'graphite', inventory: 'amber', catalogue: 'coral', intelligence: 'violet', quality: 'teal' };
const MARKS = { company: 'companies', sales: 'sales', finance: 'finance', subscriptions: 'subscriptions', tax: 'tax', returns: 'exports', legal: 'legal', inventory: 'stock', catalogue: 'products', intelligence: 'outlook', quality: 'quality' };
const hueOf = (id) => HUES[id] ?? 'graphite';
const ready = computed(() => props.categories.flatMap(({ reports }) => reports).filter(({ available }) => available).length);
const near = ref(null);

const words = ref('');
const asked = computed(() => words.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean));
const carries = (...said) => { const all = said.filter(Boolean).join(' ').toLocaleLowerCase(); return asked.value.every((word) => all.includes(word)); };
const fits = (report) => carries(report.label, report.label_ar, report.id);
const shelves = computed(() => (asked.value.length ? props.categories.map((category) => ({ ...category, reports: category.reports.filter(fits), closed: [] })).filter(({ reports }) => reports.length) : props.categories));
const narrow = useNarrow('row');
const opened = ref(new Set());
const isFolded = (category) => narrow.value && !asked.value.length && !opened.value.has(category.id);
const turn = ({ id }) => { const next = new Set(opened.value); if (!next.delete(id)) next.add(id); opened.value = next; };
const kept = computed(() => (asked.value.length ? props.saved.filter((entry) => carries(entry.name, props.saysOf(entry))) : props.saved));
</script>

<template>
  <nav class="library" :aria-label="t('reports.catalogue')">
    <Piece as="header" hue="ink" class="shelves" @pointerleave="near = null">
      <p class="shelves__many big">{{ formatNumber(ready, { locale }) }}</p>
      <div class="shelves__says">
        <h2>{{ near ? inLocale(near, 'label') : t('reports.pickTitle') }}</h2>
        <p>{{ near ? (near.available ? inLocale(near, 'description') : t('reports.unavailable')) : t('reports.pickBody') }}</p>
      </div>
      <!-- The volumes are the names under them once more, for a hand that points: whoever reads by key or by ear has the names. -->
      <UiInput id="report-find" v-model="words" class="shelves__find" type="search" autocomplete="off" :placeholder="t('reports.find')" :aria-label="t('reports.find')" />
      <div class="shelves__all" aria-hidden="true">
        <div v-for="category in categories" :key="category.id" class="shelf" :class="`hue-${hueOf(category.id)}`" :style="{ '--of': category.reports.length }">
          <template v-for="report in category.reports" :key="report.id">
            <!-- Held in a hand the shelf is a picture of how many there are, and nothing in it is a button. -->
            <span v-if="narrow" class="volume" :class="{ 'volume--none': !report.available, 'is-out': asked.length > 0 && !fits(report) }" />
            <button v-else type="button" tabindex="-1" class="volume" :class="{ 'volume--none': !report.available, 'is-near': near?.id === report.id, 'is-out': asked.length > 0 && !fits(report) }" @pointerenter="near = report" @click="emit('open', report)" />
          </template>
        </div>
      </div>
    </Piece>

    <slot />

    <p v-if="asked.length && !shelves.length && !kept.length" class="names__none" role="status">{{ t('reports.findNone') }}</p>
    <div class="names">
      <Piece v-if="kept.length" as="section" class="names__shelf">
        <h2><UiIcon name="done" :size="18" />{{ t('reports.savedTitle') }}</h2>
        <ul>
          <li v-for="entry in kept" :key="entry.id" class="names__saved">
            <button type="button" class="names__one" @click="emit('open-saved', entry)"><bdi>{{ entry.name }}</bdi><small>{{ saysOf(entry) }}</small></button>
            <button v-if="entry.mine" type="button" class="names__drop" :aria-label="t('reports.savedRemove', { name: entry.name })" @click="emit('remove-saved', entry)"><UiIcon name="close" :size="14" /></button>
          </li>
        </ul>
      </Piece>
      <Piece v-for="category in shelves" :key="category.id" as="section" class="names__shelf">
        <h2 :class="`hue-${hueOf(category.id)}`">
          <button v-if="narrow && !asked.length" type="button" class="names__fold" :aria-expanded="isFolded(category) ? 'false' : 'true'" :aria-controls="`shelf-${category.id}`" @click="turn(category)">
            <UiIcon :name="MARKS[category.id] ?? 'reports'" :size="18" />{{ inLocale(category, 'label') }}<span class="num">{{ formatNumber(category.reports.length + (category.closed ?? []).reduce((sum, group) => sum + group.reports.length, 0), { locale }) }}</span><UiIcon name="down" :size="18" class="names__turn" />
          </button>
          <template v-else><UiIcon :name="MARKS[category.id] ?? 'reports'" :size="18" />{{ inLocale(category, 'label') }}</template>
        </h2>
        <div v-show="!isFolded(category)" :id="`shelf-${category.id}`" class="names__in">
        <p v-if="category.note" class="names__note">{{ inLocale(category, 'note') }}</p>
        <template v-for="group in groupsOf(category)" :key="group.key">
          <p v-if="group.isNone" :id="`none-${category.id}`" class="names__apart">{{ t('reports.unavailable') }}</p>
          <ul :aria-labelledby="group.isNone ? `none-${category.id}` : null">
            <li v-for="report in group.rows" :key="report.id">
              <button type="button" class="names__one" :class="{ 'names__one--none': !report.available }" @click="emit('open', report)">{{ inLocale(report, 'label') }}</button>
            </li>
          </ul>
        </template>
        <!-- Those that need another permission stand on the shelf they belong to, with what opens them said once. -->
        <dl v-for="group in category.closed ?? []" :key="group.needs.en" class="names__closed">
          <dt v-for="report in group.reports" :key="report.id">{{ inLocale(report, 'label') }} <small>{{ t('reports.notOpen') }}</small></dt>
          <dd>{{ group.needs[locale] }}</dd>
        </dl>
        </div>
      </Piece>
    </div>
    <NoteLine class="names__rest" :notes="[t('reports.subtitle')]" marked />
  </nav>
</template>

<style scoped>
.library { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.library > :deep(*) { grid-column: 1 / -1 !important; }
.shelves { display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(200px, 320px); align-items: center; gap: var(--space-5); padding: var(--space-5); }
.shelves__many { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.shelves__says { min-block-size: 64px; align-content: center; }
.shelves__says h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.shelves__says p { max-inline-size: 72ch; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.shelves__all { grid-column: 1 / -1; display: flex; gap: var(--space-3); block-size: 190px; border-block-end: 6px solid var(--rest); }
.shelf { display: flex; flex: var(--of) 1 0; gap: var(--space-1); }
.volume { flex: 1 1 0; min-inline-size: 0; padding: 0; border: 0; align-self: flex-end; block-size: 88%; border-radius: var(--corner-mark) var(--corner-mark) 0 0; background: linear-gradient(to top, var(--hue-deep, var(--hue)), var(--hue)); cursor: pointer; transition: block-size var(--time-quick) var(--spring); }
.volume--none { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.volume.is-near { block-size: 100%; }
.volume.is-out { opacity: 0.22; }
.names__none { margin: 0; padding: var(--space-4) var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.names { columns: 3 300px; column-gap: var(--space-2); }
.names__shelf { display: block; break-inside: avoid; margin-block-end: var(--space-2); padding: var(--space-4) var(--space-3) var(--space-3); }
.names__shelf h2 { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-2); padding-inline: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.names__shelf h2 .icon { color: var(--hue-ink, var(--text-2)); }
.names__fold { display: flex; flex: 1; align-items: center; gap: var(--space-2); min-block-size: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.names__fold .num { margin-inline-start: auto; font-weight: var(--weight-text); color: var(--text-3); }
.names__shelf h2 .names__turn { color: var(--text-3); transition: transform var(--time-quick); }
.names__fold[aria-expanded='true'] .names__turn { transform: rotate(180deg); }
.names__apart { margin: var(--space-3) 0 0; padding-inline: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.names__rest { padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.names__shelf ul { display: grid; margin: 0; padding: 0; list-style: none; }
.names__note { margin: 0 0 var(--space-2); padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.names__one { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); inline-size: 100%; min-block-size: 38px; align-content: center; padding: var(--space-1) var(--space-2); border: 0; border-radius: var(--corner-small); background: none; color: var(--text); font: inherit; font-size: var(--type-2); text-align: start; cursor: pointer; }
.names__one:hover { background: var(--up); }
.names__one small, .names__closed small { font-size: var(--type-0); color: var(--text-3); }
.names__one--none { color: var(--text-2); }
.names__saved { display: flex; align-items: center; }
.names__drop { display: grid; flex: none; place-items: center; inline-size: 36px; block-size: 36px; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.names__drop:hover { background: var(--up); }
.names__closed { margin: 0; padding-inline: var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.names__closed dt { display: flex; justify-content: space-between; gap: var(--space-2); padding-block: var(--space-2); }
.names__closed dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
@media (max-width: 899px) { .shelves { grid-template-columns: auto minmax(0, 1fr); } .shelves__find { grid-column: 1 / -1; } }
@media (max-width: 640px) { .names__shelf { padding: var(--space-1) var(--space-2); } .names__shelf h2 { margin: 0; } .names__in { padding-block-end: var(--space-2); } .shelves { padding: var(--space-4); gap: var(--space-3); } .shelves__all { block-size: 56px; gap: var(--space-2); } .shelf { gap: 0; } }
@media (pointer: coarse), (max-width: 640px) { .volume { pointer-events: none; } }
@media (prefers-reduced-motion: reduce) { .volume, .names__turn { transition: none; } }
</style>
