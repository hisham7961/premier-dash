<script setup>
/*
 * The law on record as one sheet: a subject a row, a place a column, and where they meet the version that is held there. What is solid
 * is in force; what is hatched is still being prepared; an empty place in the grid is a subject nobody has recorded for that place.
 *
 * A cell opens its version. What most versions are called and the day they begin on are said by the page once, so a cell in force is
 * a plain field, and writes a name or a day only where it is another.
 * In a small window the same rows are read as subjects with the places under them.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    /** `[{ key, subject, subjectName, place, placeName, name, version, isUsual, day, state, isOpen, to }]`: the days and versions are written by the page. */
    cells: { type: Array, required: true },
});

const { t } = useI18n();
const narrow = useNarrow('row');

/** The fullest first, both ways, so that what is missing gathers in one corner. */
const by = (of) => Object.values(Object.groupBy(props.cells, (cell) => cell[of])).sort((a, b) => b.length - a.length);
const subjects = computed(() => by('subject').map(([{ subject, subjectName }]) => ({ key: subject, name: subjectName })));
const places = computed(() => by('place').map((held) => ({ key: held[0].place, name: held[0].placeName, held: new Set(held.map(({ subject }) => subject)).size })));
const at = (subject, place) => props.cells.filter((cell) => cell.subject === subject.key && cell.place === place.key);
</script>

<template>
  <FirstFew v-if="narrow" v-slot="{ rows: shown }" :rows="subjects" :most="6"><ul class="subjects" :aria-label="label">
    <li v-for="subject in shown" :key="subject.key">
      <strong>{{ subject.name }}</strong>
      <div class="subjects__places">
        <template v-for="place in places" :key="place.key">
          <OpenableName v-for="cell in at(subject, place)" :key="cell.key" :to="cell.to" class="chip" :class="{ 'chip--open': cell.isOpen }"><bdi>{{ place.name }}</bdi><span v-if="cell.isOpen">{{ ' ' }}{{ cell.state }}</span><span class="sr-only">{{ ' ' }}{{ cell.name }} {{ cell.version }}</span></OpenableName>
        </template>
      </div>
    </li>
  </ul></FirstFew>
  <div v-else class="grid" tabindex="0" role="region" :aria-label="label">
    <table>
      <thead>
        <tr>
          <th scope="col"><span class="sr-only">{{ t('legal.law.pack') }}</span></th>
          <th v-for="place in places" :key="place.key" scope="col"><bdi>{{ place.name }}</bdi><small class="num">{{ place.held }}</small></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="subject in subjects" :key="subject.key">
          <th scope="row">{{ subject.name }}</th>
          <td v-for="place in places" :key="place.key">
            <span v-if="at(subject, place).length === 0" class="none"><span class="sr-only">{{ t('legal.place.nothingHeld') }}</span></span>
            <span v-else class="cells">
              <OpenableName v-for="cell in at(subject, place)" :key="cell.key" :to="cell.to" class="cell" :class="{ 'cell--open': cell.isOpen }" :title="cell.name">
                <Stretch v-if="cell.isOpen" look="open" :round="8" />
                <span class="sr-only">{{ cell.name }}{{ ' ' }}</span>
                <span class="cell__says"><bdi :class="{ 'sr-only': cell.isUsual }">{{ cell.version }}</bdi><small v-if="cell.day">{{ cell.day }}</small></span>
              </OpenableName>
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.grid { overflow-x: auto; }
table { inline-size: 100%; border-spacing: var(--space-1); border-collapse: separate; font-size: var(--type-1); }
th { padding: 0; text-align: start; font-weight: var(--weight-text); color: var(--text-2); }
thead th { padding-block-end: var(--space-1); vertical-align: bottom; line-height: var(--leading-head); }
thead small { display: block; font-size: var(--type-0); color: var(--text-3); }
tbody th { min-inline-size: 118px; max-inline-size: 200px; padding-inline-end: var(--space-2); line-height: var(--leading-head); }
td { min-inline-size: 72px; padding: 0; }
.cells { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.cell { position: relative; display: grid; flex: 1 1 62px; place-items: center; min-inline-size: 0; min-block-size: 32px; overflow: clip; text-align: center; color: var(--sky-on); background: var(--sky-fill); border-radius: var(--corner-mark); text-decoration: none; transition: scale var(--time-quick) var(--spring); }
.cell small { display: block; font-size: var(--type-0); }
.cell--open { color: var(--text); background: none; }
.cell--open .stretch { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.cell__says { position: relative; padding: var(--space-1) var(--space-2); font-weight: var(--weight-name); line-height: var(--leading-head); font-size: var(--type-0); }
.cell--open .cell__says { padding-block: 0; border-radius: var(--corner-pill); background: var(--fill-b); }
.none { display: block; min-block-size: 32px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1px var(--line); }
@media (hover: hover) { a.cell:hover { scale: 1.04; } }
.subjects { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.subjects strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.subjects__places { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.chip { display: inline-flex; align-items: center; min-block-size: 44px; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--sky-on); background: var(--sky-fill); border-radius: var(--corner-pill); text-decoration: none; }
.chip--open { gap: var(--space-1); color: var(--text); background: none; box-shadow: inset 0 0 0 1.5px var(--hatch); }
</style>
