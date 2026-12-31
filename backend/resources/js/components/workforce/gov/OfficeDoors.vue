<script setup>
/*
 * The offices of the center beside each other on their corridor: the door, whose office it is, which companies are in
 * it, how it stands and what can be done about it. One office alone has its name at the size of a lead;
 * two share the corridor, each with its words beside its door.
 *
 *     <OfficeDoors :offices="rows" :label="…"><template #act="{ office }">…</template></OfficeDoors>
 */
import { computed } from 'vue';
import DoorMark from '../../marks/DoorMark.vue';
import StateMark from '../shared/StateMark.vue';
import { formatList } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the settings read them, each with `key` and `called`. */
    offices: { type: Array, required: true },
    label: { type: String, required: true },
    /** They have no office yet: a plan of a door on each row, and nothing said twice. */
    planned: Boolean,
});

const { locale } = useI18n();
/** Doors that all stand open with the act to shut them say so themselves: the word is left to whoever hears the page. */
const allOpen = computed(() => props.offices.length > 1 && props.offices.every(({ state, may }) => state === 'on' && may?.includes('turn')));
const inIt = ({ companies }) => formatList(companies.map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value);
</script>

<template>
  <ul class="doors" :class="{ 'doors--one': offices.length === 1, 'doors--two': offices.length === 2 && !planned, 'doors--planned': planned }" :aria-label="label">
    <li v-for="one in offices" :key="one.key" class="doors__one">
      <DoorMark class="doors__door" :state="one.state" :is-double="one.kind === 'group'" />
      <div class="doors__words">
        <strong class="doors__name"><bdi>{{ one.called }}</bdi></strong>
        <p v-if="one.kind === 'group'" class="doors__in">{{ inIt(one) }}</p>
        <StateMark v-if="!planned" of="office" :state="one.state" :class="{ 'sr-only': allOpen }" />
      </div>
      <div class="doors__act"><slot name="act" :office="one" /></div>
    </li>
  </ul>
</template>

<style scoped>
.doors { container: doors / inline-size; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 184px), 1fr)); gap: var(--space-6) var(--space-5); margin: 0; padding: 0; list-style: none; }
.doors__one { display: grid; grid-template-rows: auto 1fr auto; gap: var(--space-3); min-width: 0; }
.doors__door { max-inline-size: 156px; }
.doors__words { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.doors__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.doors__in { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.doors__act :deep(a) { display: inline-flex; align-items: center; min-height: 34px; font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
.doors__act:empty { display: none; }
@container doors (min-width: 640px) {
    .doors--two > .doors__one { grid-template: 'door words' auto 'door act' auto / minmax(120px, 176px) minmax(0, 1fr); align-content: start; column-gap: var(--space-5); }
    .doors--two .doors__door { grid-area: door; max-inline-size: none; }
    .doors--two .doors__words { grid-area: words; align-self: end; }
    .doors--two .doors__name { font-size: var(--type-4); }
}
/* One office is the whole corridor. */
.doors--one:not(.doors--planned) { grid-template-columns: minmax(0, 1fr); }
.doors--one:not(.doors--planned) > .doors__one { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); grid-template-rows: 1fr auto; column-gap: var(--space-6); align-items: end; }
.doors--one:not(.doors--planned) .doors__door { grid-row: 1 / 3; max-inline-size: 260px; }
.doors--one:not(.doors--planned) .doors__name { font-size: var(--type-5); }
.doors--planned { grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: var(--space-3) var(--space-7); }
.doors--planned > .doors__one { grid-template-columns: 34px minmax(0, 1fr) auto; grid-template-rows: auto; align-items: center; }
@media (max-width: 640px) {
    /* In a hand the corridor keeps its doors beside each other, two and two, so that the state of the center is in the same window. */
    .doors:not(.doors--planned, .doors--one) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-5) var(--space-4); }
    .doors:not(.doors--planned, .doors--one) > .doors__one { gap: var(--space-2); }
    .doors:not(.doors--planned, .doors--one) .doors__door { max-inline-size: 104px; }
    .doors--one:not(.doors--planned) .doors__name { font-size: var(--type-4); }
    .doors--one:not(.doors--planned) > .doors__one { grid-template-columns: 104px minmax(0, 1fr); column-gap: var(--space-4); align-items: center; }
}
</style>
