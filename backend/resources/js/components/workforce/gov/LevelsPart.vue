<script setup>
/*
 * What the employees of an office may do, as one flight of steps. Every act lies once, by its name, on the step it is begun by itself from; the paler
 * tread before it is where it is done only when somebody asks. Whoever works at a level stands on the highest step it reaches. An act a rule narrows
 * is black with the mark of that rule, and leads to it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { markOfRule, nameOf, namesOf, stepsOf, whoOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    levels: { type: Array, required: true }, acts: { type: Array, required: true },
    /** The rules in force: `[{ id, act, rule, department, brand, activity, data }]`. */
    policies: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});
/** The act that is pointed at, here or in the rules beside. */
const near = defineModel('near', { type: String, default: null });
defineEmits(['rule']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.levels.${key}`, values);
const isNarrow = useNarrow('row');
/** More of them than these stand as faces alone, each with its name for whoever points at it or hears it. */
const NAMED = 3;

const ruleOf = (act) => props.policies.filter((one) => one.act.key === act.key).sort((one, other) => (other.rule.key === 'forbid') - (one.rule.key === 'forbid'))[0] ?? null;
const isPart = (rule) => Boolean(rule.department || rule.brand || rule.activity || rule.data);
const steps = computed(() => stepsOf(props.acts).map((step, row) => ({
    ...step, row: row + 2, key: `${step.from}/${step.itself}`,
    acts: step.acts.map((one) => { const rule = ruleOf(one); return { key: one.key, name: nameOf(one, locale.value), rule: rule && { id: rule.id, icon: markOfRule(rule.rule), key: rule.rule.key, name: nameOf(rule.rule, locale.value), isPart: isPart(rule) } }; }),
    said: step.itself === null ? word('onlyAsked', { acts: formatList(namesOf(step.acts, locale.value), locale.value) }) : null,
})));
const top = computed(() => steps.value.at(-1)?.row ?? 2);
/** From the highest level down, as they stand: each on the first step that somebody may ask it for. */
const flight = computed(() => [...props.levels].sort((one, other) => other.level - one.level).map((one) => ({
    ...one, name: nameOf(one, locale.value), says: inLocale(one, 'says', locale.value), who: one.employees.map(whoOf), at: Math.max(2, steps.value.find(({ from }) => from <= one.level)?.row ?? top.value),
    steps: steps.value.filter(({ from, itself }) => (itself ?? from) === one.level),
})));
/** That nobody works at any level is said once, under all of them. */
const hasAnybody = computed(() => props.levels.some(({ employees }) => employees.length > 0));
const levelName = (level) => { const one = props.levels.find((it) => it.level === level); return one ? nameOf(one, locale.value) : t(`workforce.parts.level.names.${level}`); };
const aloud = ({ from, itself }) => [`${word('asked')}: ${levelName(from)}`, itself !== null && `${word('itself')}: ${levelName(itself)}`].filter(Boolean).join('. ');
</script>

<template>
  <Tile rank="lead" :title="word('title')" :grips="grips">
    <ol class="flight" :style="{ '--of': levels.length }" @mouseleave="near = null">
      <li v-for="one in flight" :key="one.level" class="flight__level">
        <div class="stands" :style="{ '--at': one.level, '--on': one.at }">
          <h3><small>{{ t(`workforce.parts.level.names.${one.level}`) }}</small>{{ ' ' }}{{ one.name }}</h3>
          <p>{{ one.says }}</p>
          <template v-if="hasAnybody">
            <h4 class="sr-only">{{ word('who') }}</h4>
            <ul v-if="one.who.length > 0" class="stands__who" :class="{ 'is-named': one.who.length <= NAMED }">
              <li v-for="who in one.who" :key="who.id"><OpenableName :to="who.to" :title="nameOf(who, locale)"><WhoFace :who="who" :size="isNarrow ? 36 : 28" /><bdi :class="{ 'sr-only': one.who.length > NAMED }">{{ nameOf(who, locale) }}</bdi></OpenableName></li>
            </ul>
            <p v-else class="stands__none">{{ word('nobody') }}</p>
          </template>
        </div>
        <div v-for="step in one.steps" :key="step.key" class="step" :class="{ 'is-ground': step.itself === null }" :style="{ '--row': step.row, '--from': step.from, '--itself': step.itself ?? levels.length + 1 }">
          <p class="sr-only">{{ aloud(step) }}</p>
          <p v-if="step.said" class="step__asked">{{ step.said }}</p>
          <span v-else-if="step.itself > step.from" class="step__asked" aria-hidden="true" />
          <ul v-if="step.itself !== null" class="step__own">
            <li v-for="act in step.acts" :key="act.key" :class="{ 'is-near': near === act.key }" @mouseenter="near = act.key">
              <button v-if="act.rule" type="button" :class="`is-${act.rule.key}`" @focus="near = act.key" @blur="near = null" @click="$emit('rule', act.rule.id)">
                <UiIcon :name="act.rule.icon" :size="16" /><span>{{ act.name }}<span class="sr-only">, {{ act.rule.name }}</span>{{ ' ' }}<small v-if="act.rule.isPart">{{ word('inPart') }}</small></span>
              </button>
              <span v-else>{{ act.name }}</span>
            </li>
          </ul>
        </div>
      </li>
    </ol>
    <p v-if="!hasAnybody" class="flight__none">{{ t('workforce.people.organisation.empty') }}</p>
    <template #foot>
      <div class="flight__foot">
        <p class="flight__key"><span><i class="is-own" aria-hidden="true" />{{ word('itself') }}</span><span><i aria-hidden="true" />{{ word('asked') }}</span></p>
        <p>{{ word('note') }}</p>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.flight { --pale: color-mix(in srgb, var(--sky-hue) 24%, transparent); display: grid; grid-template-columns: repeat(var(--of), minmax(0, 1fr)); grid-auto-rows: auto; gap: var(--space-1); flex: 1 1 auto; margin: 0; padding: 0; list-style: none; }
.flight__level { display: contents; }
.flight p, .flight ul, .flight h3, .flight__foot p { margin: 0; padding: 0; list-style: none; }
.stands { grid-column: var(--at); grid-row: 1 / var(--on); align-self: end; display: grid; gap: var(--space-1); min-inline-size: 0; padding: 0 0 var(--space-3); padding-inline-start: var(--space-3); }
.stands h3 { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.stands h3 small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.stands p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.stands .stands__none { color: var(--text-3); }
.stands__who { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-block-start: var(--space-2) !important; }
.stands__who a, .stands__who span { color: inherit; text-decoration: none; }
.stands__who a { display: inline-flex; align-items: center; gap: var(--space-2); border-radius: var(--corner-small); }
.stands__who.is-named { gap: var(--space-2) var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.step { grid-column: var(--from) / -1; grid-row: var(--row); display: flex; min-block-size: 44px; border-radius: var(--corner-small); overflow: hidden; background: var(--pale); }
.step__asked { flex: none; box-sizing: border-box; inline-size: calc((100% + var(--space-1)) * (var(--itself) - var(--from)) / (var(--of) + 1 - var(--from))); }
.is-ground .step__asked { padding: var(--space-3) !important; font-size: var(--type-2); line-height: var(--leading-head); }
.step__own { flex: 1 1 auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 124px), 1fr)); align-content: center; gap: var(--space-1) var(--space-3); min-inline-size: 0; padding: var(--space-3) !important; border-radius: var(--corner-small); background: var(--sky-fill, var(--sky-hue)); color: var(--sky-on); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.step__own li { display: flex; align-items: center; min-inline-size: 0; min-block-size: 28px; }
.step__own li > * { overflow-wrap: anywhere; }
.step__own button > svg { flex: none; }
.step__own button { display: inline-flex; align-items: center; gap: var(--space-2); margin-inline-start: calc(-1 * var(--space-2)); padding: var(--space-1) var(--space-3) var(--space-1) var(--space-2); border: 0; border-radius: var(--corner-small); background: var(--sky-on); color: var(--sky-lit); font: inherit; text-align: start; cursor: pointer; }
.step__own small { display: block; font-size: var(--type-0); font-weight: var(--weight-text); }
.step__own .is-approve :deep(svg) { color: var(--amber-hue); }
.step__own .is-forbid :deep(svg) { color: var(--coral-hue); }
.step__own .is-near > * { text-decoration: underline; text-underline-offset: var(--space-1); }
.flight__none { margin: var(--space-3) 0 0; font-size: var(--type-2); }
.flight__foot { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.flight__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); color: var(--text); }
.flight__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.flight__key i { flex: none; inline-size: 20px; block-size: 12px; border-radius: var(--corner-mark); background: color-mix(in srgb, var(--sky-hue) 24%, transparent); }
.flight__key .is-own { background: var(--sky-hue); }
/* In a hand the flight is walked down: a level, and under it the step it adds, a tread further in for every level it stands higher. */
@media (max-width: 899px) {
    .flight { --tread: 20px; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
    .flight__level { display: grid; gap: var(--space-1); }
    .stands { grid-area: auto; padding: 0 0 var(--space-2); }
    .step { grid-area: auto; margin-inline-start: calc(var(--tread) * (var(--from) - 1)); }
    .step__asked { inline-size: calc(var(--tread) * (var(--itself) - var(--from))); }
    .is-ground .step__asked { inline-size: 100%; }
    .step__own { grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); }
}
</style>
