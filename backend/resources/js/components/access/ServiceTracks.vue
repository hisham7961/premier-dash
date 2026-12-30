<script setup>
/*
 * How far each outside service has come: its key is stored, it is turned on, it was proven to answer. Three different things, and a track
 * for each service runs solid as far as it has come and hatched from there. A row is a press: it opens what is told of the service.
 *
 *     <ServiceTracks v-model:chosen="open" :services="[{ key, name, purpose, says, state, steps: [{ key, says, state }] }]" :steps="[…names]" :label="…">
 *         <template #open="{ service }"> what stands under the row in a small window </template>
 *     </ServiceTracks>
 *
 * A step is `done`, `next`, `ahead`, `wrong`, or `unknown` where nothing but its use can prove it. `state` is the mark of the whole service in a
 * small window: `on`, `off`, `none`, `wrong`, `unproven`.
 */
import UiIcon from '../UiIcon.vue';

defineProps({
    services: { type: Array, required: true },
    /** What the three steps are called, in their order. */
    steps: { type: Array, required: true },
    label: { type: String, required: true },
    /** The row opens in its own place, for a window without room beside it. */
    inPlace: { type: Boolean, default: false },
});
const chosen = defineModel('chosen', { type: String, default: null });
const MARK = { on: 'check', off: 'pause', none: 'plus', wrong: 'alert', unproven: 'definitions' };
const STEP = { done: 'check', wrong: 'alert', unknown: 'definitions' };
</script>

<template>
  <div class="tracks" :class="{ 'tracks--in-place': inPlace }">
    <div class="tracks__heads">
      <span class="tracks__first"><slot name="first" /></span>
      <span v-for="step in steps" :key="step" class="tracks__head" aria-hidden="true">{{ step }}</span>
    </div>
    <ul class="tracks__rows" :aria-label="label">
      <li v-for="service in services" :key="service.key" class="tracks__row" :class="{ 'is-open': service.key === chosen }">
        <span class="tracks__whole" :class="`is-${service.state}`" aria-hidden="true"><UiIcon :name="MARK[service.state]" :size="18" /></span>
        <span class="tracks__name">
          <button type="button" :aria-expanded="inPlace ? String(service.key === chosen) : null" :aria-pressed="inPlace ? null : String(service.key === chosen)" @click="chosen = inPlace && service.key === chosen ? null : service.key"><bdi>{{ service.name }}</bdi></button>
          <span>{{ service.purpose }}</span>
          <span class="tracks__says" :class="{ 'is-wrong': service.state === 'wrong' }">{{ service.says }}</span>
        </span>
        <ol class="tracks__steps">
          <li v-for="(step, n) in service.steps" :key="step.key" class="tracks__step" :class="`is-${step.state}`">
            <i class="tracks__line" aria-hidden="true" />
            <span class="tracks__mark" aria-hidden="true"><UiIcon v-if="STEP[step.state]" :name="STEP[step.state]" :size="16" /></span>
            <span class="tracks__when"><span class="sr-only">{{ steps[n] }}: </span>{{ step.says }}</span>
          </li>
        </ol>
        <UiIcon class="tracks__more" name="chevron" :size="18" aria-hidden="true" />
        <div v-if="inPlace && service.key === chosen" class="tracks__open"><slot name="open" :service="service" /></div>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.tracks { container-type: inline-size; --mark: 38px; --thick: 14px; }
.tracks__heads, .tracks__row { display: grid; grid-template-columns: minmax(0, 4fr) repeat(3, minmax(0, 3fr)); }
.tracks__heads { align-items: end; margin-block-end: var(--space-2); }
.tracks__head { padding-inline: var(--space-2); color: var(--text-2); font-size: var(--type-1); text-align: center; }
.tracks__rows, .tracks__steps { margin: 0; padding: 0; list-style: none; }
.tracks__row { position: relative; align-items: center; min-block-size: 92px; padding-block: var(--space-2); border-radius: var(--corner-tile); }
.tracks__row.is-open { background: color-mix(in srgb, var(--text) 9%, transparent); }
.tracks__row:has(.tracks__name > button:hover):not(.is-open) { background: color-mix(in srgb, var(--text) 5%, transparent); }
.tracks__name { display: grid; justify-items: start; gap: 0; min-inline-size: 0; padding-inline: var(--space-4) var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.tracks__name > button { padding: 0; border: 0; background: none; color: var(--text); font-family: inherit; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; cursor: pointer; }
/* The whole row is the press. */
.tracks__name > button { position: static; }
.tracks__name > button::after { content: ''; position: absolute; inset: 0; border-radius: var(--corner-tile); }
.tracks__name > button:focus-visible { outline: none; }
.tracks__name > button:focus-visible::after { outline: 2px solid var(--text); outline-offset: -2px; }
.tracks__whole, .tracks__more, .tracks__says { display: none; }
.tracks__steps { grid-column: 2 / -1; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.tracks__step { position: relative; display: grid; justify-items: center; gap: var(--space-1); min-inline-size: 0; }
.tracks__line { position: absolute; inset-block-start: calc((var(--mark) - var(--thick)) / 2); inset-inline: calc(var(--mark) / 2 - 50%) calc(50% + var(--mark) / 2); block-size: var(--thick); }
.tracks__step:first-child > .tracks__line { inset-inline-start: 0; border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.tracks__step > .tracks__line { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 8px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.tracks__step:is(.is-done) > .tracks__line { background: var(--teal-hue); box-shadow: none; }
.tracks__mark { position: relative; display: grid; place-items: center; inline-size: var(--mark); block-size: var(--mark); border: 2px dashed var(--edge); border-radius: var(--corner-pill); color: var(--text); }
.is-done > .tracks__mark { border: 0; background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.is-next > .tracks__mark { border: 3px solid var(--text); }
.is-unknown > .tracks__mark { border: 2px dotted var(--text-3); }
.is-wrong > .tracks__mark { border: 0; background: linear-gradient(150deg, var(--coral-from), var(--coral-to)); color: var(--coral-on); }
.tracks__when { padding-inline: var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); text-align: center; }
.is-next > .tracks__when { color: var(--text); font-weight: var(--weight-name); }
.tracks__open { grid-column: 1 / -1; position: relative; z-index: 1; min-inline-size: 0; }

/* In a small place a service is one row: its mark, what it is for, how it stands and since when. The way it has come is a thin line under that. */
@container (max-width: 640px) {
  .tracks__head { display: none; }
  .tracks__heads { grid-template-columns: minmax(0, 1fr); }
  .tracks__row { grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-3) var(--space-3); padding: var(--space-3); }
  .tracks__row + .tracks__row { margin-block-start: var(--space-1); }
  .tracks__name { padding: 0; }
  .tracks__says { display: block; color: var(--text); }
  .tracks__says.is-wrong { color: var(--coral-ink); }
  .tracks__whole { display: grid; place-items: center; inline-size: 44px; block-size: 44px; border-radius: var(--corner-pill); }
  .tracks__whole.is-on { background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
  .tracks__whole.is-off { border: 2px solid var(--edge); color: var(--text); }
  .tracks__whole.is-none { border: 1.5px dashed var(--edge); color: var(--text-2); }
  .tracks__whole.is-unproven { border: 2px dotted var(--text-3); color: var(--text); }
  .tracks__whole.is-wrong { background: linear-gradient(150deg, var(--coral-from), var(--coral-to)); color: var(--coral-on); }
  .tracks__more { display: block; grid-area: 1 / 3; color: var(--text-3); transform: rotate(90deg); transition: transform var(--time-quick) var(--spring); }
  .is-open > .tracks__more { transform: rotate(-90deg); }
  .tracks__steps { grid-column: 1 / -1; gap: var(--space-1); }
  .tracks__line, .tracks__step:first-child > .tracks__line { position: static; inline-size: 100%; block-size: 6px; border-radius: var(--corner-pill); }
  .tracks__step.is-wrong > .tracks__line { background: var(--coral-hue); box-shadow: none; }
  .tracks__mark { display: none; }
  .tracks__when { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
</style>
