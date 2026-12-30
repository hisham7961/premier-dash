<script setup>
/*
 * What was found, by how strong it is, and each place once: how well it fits, what speaks for it and against it, and under its name every time it
 * was found, as what and what was answered. The same shop is met as a rival, a supplier and a partner, and its reasons are the same each time.
 *
 *     <FoundPlaces :strengths="[{ key, name, means, hue, places: [{ key, name, host, fit, for, against, isGuess, finds: [{ id, to, as, about, state, answer: 'yes' | 'waits' | 'no' }] }] }]" :out-of :unknown :guess />
 */
import { RouterLink } from 'vue-router';
import { isolateFigures } from '../../figureText.js';

defineProps({ strengths: { type: Array, required: true }, outOf: { type: String, required: true }, unknown: { type: String, required: true }, guess: { type: String, required: true } });
</script>

<template>
  <div class="places">
    <section v-for="one in strengths" :key="one.key" :class="`hue-${one.hue}`">
      <h3><i :class="{ 'is-open': one.open }" aria-hidden="true" />{{ one.name }}<small v-if="one.means">{{ one.means }}</small></h3>
      <ul>
        <li v-for="place in one.places" :key="place.key">
          <p class="places__fit"><template v-if="place.fit !== null"><b class="num">{{ place.fit }}</b><small>{{ outOf }}</small></template><small v-else>{{ unknown }}</small></p>
          <div class="places__says">
            <h4><RouterLink :to="place.finds[0].to"><bdi>{{ place.name }}</bdi></RouterLink><small v-if="place.host"><bdi>{{ place.host }}</bdi></small></h4>
            <p v-if="place.for">{{ isolateFigures(place.for) }}</p>
            <p v-if="place.against" class="is-against">{{ isolateFigures(place.against) }}</p>
            <p v-if="place.isGuess" class="is-against">{{ guess }}</p>
          </div>
          <ul class="places__as">
            <li v-for="find in place.finds" :key="find.id"><RouterLink :to="find.to"><i :class="`is-${find.answer}`" aria-hidden="true" /><b>{{ find.as }}</b><span>{{ isolateFigures(find.about) }}</span><em>{{ find.state }}</em></RouterLink></li>
          </ul>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.places { display: grid; gap: var(--space-6); min-width: 0; }
.places ul { margin: 0; padding: 0; list-style: none; }
.places section > ul { display: grid; gap: var(--space-5); }
.places h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-4); font-size: var(--type-2); font-weight: var(--weight-name); }
.places h3 i { align-self: center; inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--hue); }
.places h3 i.is-open { background: none; box-shadow: inset 0 0 0 3px var(--hue); }
.places h3 small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.places section > ul > li { display: grid; grid-template-columns: 5rem minmax(0, 1fr) minmax(0, 33rem); gap: var(--space-2) var(--space-5); align-items: start; }
.places__fit { display: grid; justify-items: start; margin: 0; line-height: var(--leading-tight); }
.places__fit b { font-size: var(--type-5); font-weight: var(--weight-lead); }
.places__fit small { font-size: var(--type-1); color: var(--text-3); }
.places__says { display: grid; gap: var(--space-1); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.places__says h4 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.places__says h4 a { color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.places__says h4 a:hover, .places__says h4 a:focus-visible { text-decoration: underline; }
.places__says h4 small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.places__says p { max-inline-size: 40rem; margin: 0; }
.places__says .is-against { color: var(--text-3); }
.places__as { display: grid; gap: var(--space-2); min-width: 0; }
.places__as a { display: grid; grid-template-columns: 14px 5rem minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-2); color: var(--text); font-size: var(--type-1); line-height: var(--leading-head); text-decoration: none; }
.places__as a:hover b, .places__as a:focus-visible b { text-decoration: underline; }
.places__as b { font-weight: var(--weight-name); }
.places__as span { color: var(--text-3); }
.places__as em { font-style: normal; }
.places__as i { align-self: center; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); }
.places__as .is-yes { background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.places__as .is-waits { box-shadow: inset 0 0 0 2.5px var(--sky-hue); }
.places__as .is-no { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4px); }
@media (max-width: 899px) {
    .places section > ul > li { grid-template-columns: 3.5rem minmax(0, 1fr); }
    .places__fit b { font-size: var(--type-4); }
    .places__as { grid-column: 2; margin-block-start: var(--space-1); }
    .places__as a { grid-template-columns: 14px minmax(0, 1fr) auto; min-block-size: 44px; align-content: center; }
    .places__as span { grid-column: 1 / -1; grid-row: 2; }
}
</style>
