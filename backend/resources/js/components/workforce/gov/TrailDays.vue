<script setup>
/*
 * What was done, by the day and by who did it: whoever did several things in a row is named once, and so is the minute.
 * `large` is the trail of an office that has just begun, where these few are all there is on the page.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';

const props = defineProps({
    /** `[{ id, at, day, number, month, clock, what, about, to, said: [{ key, label, text }], who }]`, the newest first. */
    entries: { type: Array, required: true },
    large: Boolean,
});
defineEmits(['point']);

const runs = (some) => some.reduce((all, one) => { const last = all.at(-1); if (last?.who.key === one.who.key) last.some.push(one); else all.push({ who: one.who, some: [one] }); return all; }, []);
const days = computed(() => [...Map.groupBy(props.entries, ({ day }) => day).entries()].map(([day, some]) => ({ day, number: some[0].number, month: some[0].month, runs: runs(some) })));
</script>

<template>
  <div class="days" :class="{ 'days--large': large }" @mouseleave="$emit('point', null)">
    <section v-for="one in days" :key="one.day" class="day" :aria-label="one.day">
      <h2><strong class="num">{{ one.number }}</strong><span>{{ one.month }}</span></h2>
      <div class="day__runs">
        <div v-for="run in one.runs" :key="run.some[0].id" class="run">
          <p class="run__who"><WhoFace v-if="run.who.face" :who="run.who.face" :size="32" /><strong><bdi>{{ run.who.name }}</bdi></strong></p>
          <ol>
            <li v-for="(act, n) in run.some" :key="act.id" @mouseenter="$emit('point', act.id)" @focusin="$emit('point', act.id)">
              <time class="num" :class="{ 'sr-only': n > 0 && run.some[n - 1].clock === act.clock }" :datetime="act.at">{{ act.clock }}</time>
              <div class="act">
                <p class="act__what">{{ act.what }}<template v-if="act.about">{{ ' ' }}<span class="act__about"><OpenableName :to="act.to">{{ act.about }}</OpenableName></span></template></p>
                <p v-for="change in act.said" :key="change.key" class="act__said"><span>{{ change.label }}</span> {{ change.text }}</p>
              </div>
            </li>
          </ol>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.day { display: grid; grid-template-columns: 116px minmax(0, 1fr); gap: var(--space-4) var(--space-5); padding-block: var(--space-5); }
.day + .day { border-block-start: 1px solid var(--line); }
.day h2 { position: sticky; inset-block-start: var(--space-4); align-self: start; display: grid; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.day h2 strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.day__runs { display: grid; gap: var(--space-5); min-width: 0; }
.run { display: grid; grid-template-columns: 172px minmax(0, 1fr); gap: var(--space-2) var(--space-5); align-items: start; }
.run__who { display: flex; align-items: center; gap: var(--space-2); margin: 0; min-height: 28px; font-size: var(--type-1); line-height: var(--leading-head); }
.run__who strong { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.run ol { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.run li { display: grid; grid-template-columns: 56px minmax(0, 1fr); gap: var(--space-3); align-items: baseline; border-radius: var(--corner-small); }
.run time:not(.sr-only) { font-size: var(--type-1); color: var(--text-3); }
.act { grid-column: 2; min-width: 0; }
.act p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.act__about { color: var(--text-2); font-size: var(--type-1); }
.act .act__said { font-size: var(--type-1); }
.act__said span { color: var(--text-2); }
.days--large .day h2 strong { font-size: var(--type-7); }
.days--large .act__what { font-size: var(--type-4); line-height: var(--leading-head); }
.days--large .run ol { gap: var(--space-5); }
@media (max-width: 900px) { .run { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 760px) {
    .day { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
    .day h2 { position: static; display: flex; align-items: baseline; gap: var(--space-2); }
    .day h2 strong { font-size: var(--type-5); }
    .days--large .act__what { font-size: var(--type-3); }
}
</style>
