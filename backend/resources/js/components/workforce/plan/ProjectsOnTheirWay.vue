<script setup>
/*
 * The open projects on the way each of them goes: planned, approved, worked on, decided. A line a project, in the order of what comes first. Its line is whole
 * as far as it has come and its mark stands where it is now; between approval and decision its parts are drawn, full where done, hatched where it goes on without.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { eachItsWay, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET projects`, open ones. */
    projects: { type: Array, required: true },
    /** How many stand in each state, as the server counted them. */
    counts: { type: Object, default: () => ({}) },
    /** The one that is told of beside the drawing: why it comes first is said there. */
    told: { type: Number, default: null },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.list.${key}`, values);
const STOPS = [['planning'], ['proposed'], ['running', 'stuck'], ['to_decide']];
/** More parts than this are a line and no pieces. */
const MOST = 12;
const stops = computed(() => STOPS.map((states) => ({ key: states[0], label: word(`stops.${states[0]}`), count: states.reduce((all, state) => all + (props.counts[state]?.count ?? 0), 0) })));
const lines = computed(() => props.projects.map((project) => {
    const { all = 0, done = 0, without = 0 } = project.steps ?? {};

    return {
        project, at: STOPS.findIndex((states) => states.includes(project.state)), look: toldAs('project', project.state),
        parts: all > 0 && all <= MOST ? Array.from({ length: all }, (_, n) => (n < done ? 'done' : n >= all - without ? 'without' : 'open')) : [],
        count: all > 0 ? tn('workforce.parts.steps.of', all, { done }) : word('noPlan'),
        without: without > 0 ? tn('workforce.chief.list.without', without) : null,
        day: project.due_on ? word('due', { day: formatDate(project.due_on, locale.value) }) : null,
        because: project.id === props.told ? [] : reasonsOf(project).map((one) => inLocale(one, 'text', locale.value)),
    };
}));
/** That it waits for a person is where its mark stands, and that its priority is the usual one is no reason worth a word. */
function reasonsOf(project) {
    return (project.comes_first?.because ?? []).filter(({ key }) => key !== 'waits_for_a_person' && (key !== 'pressed' || ['high', 'urgent'].includes(project.priority))).slice(0, 2);
}
</script>

<template>
  <Tile rank="lead" class="ways" :title="word('onTheirWay')" :grips="grips">
    <div class="ways__stops" aria-hidden="true">
      <p v-for="stop in stops" :key="stop.key" :class="{ 'ways__none': stop.count === 0 }"><strong>{{ formatNumber(stop.count, { locale }) }}</strong>{{ ' ' }}{{ stop.label }}</p>
    </div>
    <ul>
      <li v-for="line in lines" :key="line.project.id">
        <WhoFace v-if="line.project.responsible" :who="line.project.responsible" :size="40" />
        <span v-else class="ways__nobody" aria-hidden="true" />
        <div class="ways__what">
          <p class="ways__name"><OpenableName :to="line.project.to"><bdi>{{ eachItsWay(line.project.title) }}</bdi></OpenableName></p>
          <p class="ways__under"><bdi v-if="line.project.responsible">{{ inLocale(line.project.responsible, 'name', locale) }}</bdi><span v-else>{{ t('workforce.parts.nobody') }}</span><span v-if="line.day">{{ isolateFigures(line.day) }}</span><span v-for="one in line.because" :key="one">{{ isolateFigures(one) }}</span></p>
          <p v-if="line.project.why" class="ways__under">{{ inLocale(line.project.why, 'text', locale) }}</p>
        </div>
        <div class="ways__track" :style="{ '--at': line.at }" :class="`is-${line.look.tone}`">
          <span v-for="(stop, n) in stops" :key="stop.key" class="ways__stop" :class="{ 'is-past': n < line.at, 'is-now': n === line.at }">
            <i v-if="n === line.at" class="ways__mark"><UiIcon :name="line.look.icon" :size="18" /></i>
            <span v-if="n === 2 && line.parts.length > 0" class="ways__parts" aria-hidden="true"><i v-for="(part, p) in line.parts" :key="p" :class="`is-${part}`" /></span>
          </span>
        </div>
        <p class="ways__says"><strong>{{ t(`workforce.parts.states.project.${line.project.state}`) }}</strong><span>{{ isolateFigures(line.count) }}</span><span v-if="line.without">{{ isolateFigures(line.without) }}</span></p>
      </li>
    </ul>
    <slot />
  </Tile>
</template>

<style scoped>
.ways { container: ways / inline-size; }
.ways p { margin: 0; }
.ways ul { display: grid; margin: 0; padding: 0; list-style: none; }
.ways li, .ways__stops { display: grid; grid-template-columns: 56px minmax(0, 4.4fr) repeat(2, minmax(88px, 1.4fr)) minmax(0, 3.4fr) minmax(76px, 1fr) minmax(0, 2.8fr); align-items: center; row-gap: var(--space-2); }
.ways li { min-block-size: 88px; padding-block: var(--space-3); }
.ways li + li { border-block-start: 1px solid var(--line); }
.ways__nobody { inline-size: 40px; block-size: 40px; border: 1px dashed var(--edge); border-radius: var(--corner-pill); }
.ways__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.ways__name :deep(a) { color: inherit; text-decoration: none; }
.ways__name :deep(a:hover) { text-decoration: underline; }
.ways__under, .ways__says { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ways__says strong { flex: 0 0 100%; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.ways__stops { align-items: end; padding-block-end: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.ways__stops strong { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text); }
.ways__stops .ways__none, .ways__stops .ways__none strong { color: var(--text-3); }
.ways__stops p:first-child { grid-column: 3; }
.ways__stops strong { display: block; }
.ways__what { padding-inline-end: var(--space-4); }
.ways__says { padding-inline-start: var(--space-4); }
.ways__track { display: grid; grid-column: 3 / 7; grid-template-columns: subgrid; align-items: center; min-block-size: 44px; }
.ways__stop { position: relative; display: flex; align-items: center; gap: var(--space-2); block-size: 100%; }
.ways__stop::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: calc(50% - 1px); border-block-start: 2px dotted var(--text-3); }
.ways__stop.is-past::before { border-block-start-style: solid; border-color: var(--sky-hue); }
.ways__stop:last-child:not(.is-now)::after { content: ''; position: absolute; inset-inline-end: 0; inline-size: 12px; block-size: 12px; border: 2px solid var(--text-3); border-radius: var(--corner-pill); background: var(--tile); }
.ways__stop:last-child.is-now::before { display: none; }
.ways__mark { position: relative; flex: none; display: grid; place-items: center; inline-size: 44px; block-size: 44px; border-radius: var(--corner-pill); background: var(--sky-hue); color: var(--sky-on); }
.is-warning .ways__mark { background: var(--amber-hue); color: var(--amber-on); }
.is-danger .ways__mark { background: var(--coral-hue); color: var(--coral-on); }
.ways__parts { position: relative; flex: 1 1 0; display: flex; gap: var(--space-1); min-inline-size: 0; padding-inline-end: var(--space-2); }
.ways__parts i { flex: 1 1 0; block-size: 20px; border: 2px solid var(--text-3); border-radius: var(--corner-pill); background: var(--tile); }
.ways__parts .is-done { border-color: var(--sky-hue); background: var(--sky-hue); }
.ways__parts .is-without { border-color: transparent; background: repeating-linear-gradient(135deg, var(--hatch) 0 3px, var(--tile) 3px 7px); }
@container ways (max-width: 739px) {
  .ways__stops { display: none; }
  .ways li { grid-template-columns: 56px minmax(0, 1fr); }
  .ways__track { grid-column: 1 / -1; grid-template-columns: 1fr 1fr 3fr 44px; }
  .ways__says { grid-column: 1 / -1; padding: 0; }
  .ways__says strong { flex-basis: auto; font-size: var(--type-1); }
  .ways__what { padding: 0; }
}
</style>
