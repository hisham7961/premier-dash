<script setup>
/*
 * The parts of a plan nobody has: which role, why, whether the plan can begin without it, and who could do it
 * instead. Nothing is given to anybody until somebody presses: `settle` carries what `known` takes.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import WaysOut from '../shared/WaysOut.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** Whether the reader may settle it here. */
    may: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
defineEmits(['settle']);

/** As many are offered by name. Everybody else is found by changing the plan. */
const MOST = 3;

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.missing.${key}`, values);
const name = (one) => asWritten(inLocale(one, 'name', locale.value));
const rows = computed(() => props.plan.missing.map((one) => ({ ...one, title: inLocale(props.plan.steps.find(({ key }) => key === one.step), 'title', locale.value) })));
const offered = computed(() => rows.value.filter(({ instead }) => instead.length > 0));
/** Parts that are missing for the same reason, with the same to follow, stand together under it: it is said once. */
const reasons = computed(() => {
    const groups = new Map();
    rows.value.forEach((one) => {
        const key = JSON.stringify([one.why, one.needed, one.ways ?? null, one.instead.length > 0]);
        groups.set(key, [...(groups.get(key) ?? []), one]);
    });

    return [...groups].map(([key, those]) => ({ key, first: those[0], rows: those })).sort((one, other) => other.first.needed - one.first.needed);
});
</script>

<template>
  <p v-if="rows.length === 0" class="fine">{{ word('none') }}</p>
  <template v-else>
    <div class="reasons"><section v-for="group in reasons" :key="group.key" class="gaps">
      <p :class="{ gaps__stops: group.first.needed }">{{ isolateFigures(inLocale(group.first.why, 'text', locale)) }} {{ word(group.first.needed ? 'needed' : 'goesOn') }}<template v-if="group.first.instead.length === 0">{{ ' ' }}{{ word('nobody') }}</template></p>
      <WaysOut :ways="group.first.ways" />
      <ul>
        <li v-for="one in group.rows" :key="one.step">
          <h3><bdi>{{ one.title }}</bdi> <span v-if="one.role"><bdi>{{ inLocale(one.role, 'name', locale) }}</bdi></span></h3>
          <div v-if="may" class="gaps__ways">
            <UiButton v-for="who in one.instead.slice(0, MOST)" :key="who.id" size="sm" :disabled="busy" @click="$emit('settle', { who: { [one.step]: who.id } })">{{ word('give', { name: name(who) }) }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="busy" @click="$emit('settle', { without: [one.step] })">{{ word('without') }}</UiButton>
          </div>
        </li>
      </ul>
    </section></div>
    <div v-if="may" class="gaps__ways">
      <UiButton v-if="offered.length > 1" size="sm" :disabled="busy" @click="$emit('settle', { take_instead: true })">{{ word('all') }}</UiButton>
      <OpenableLink v-if="offered.length < rows.length" class="gaps__way" to="/workforce/employees">{{ word('hire') }}</OpenableLink>
    </div>
  </template>
</template>

<style scoped>
.fine { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.reasons { container-type: inline-size; margin-block-end: var(--space-4); }
.gaps + .gaps { margin-block-start: var(--space-4); }
@container (min-width: 900px) { .gaps ul { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--space-6); } }
.gaps p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.gaps .gaps__stops { color: var(--critical); }
.gaps ul { margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.gaps li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); min-block-size: 52px; padding: var(--space-2) 0; }
.gaps li { border-block-end: 1px solid var(--line); }
.gaps h3 { flex: 1 1 200px; min-width: 0; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.gaps h3 span { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.gaps__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.gaps__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); }
</style>
