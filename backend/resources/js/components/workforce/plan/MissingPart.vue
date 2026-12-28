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
</script>

<template>
  <p v-if="rows.length === 0" class="fine">{{ word('none') }}</p>
  <template v-else>
    <ul class="gaps">
      <li v-for="one in rows" :key="one.step">
        <h3><bdi>{{ one.title }}</bdi></h3>
        <p :class="{ 'gaps__stops': one.needed }">{{ isolateFigures(inLocale(one.why, 'text', locale)) }} <bdi v-if="one.role">({{ inLocale(one.role, 'name', locale) }})</bdi></p>
        <WaysOut :ways="one.ways" />
        <p :class="{ 'gaps__stops': one.needed }">{{ word(one.needed ? 'needed' : 'goesOn') }}<template v-if="one.instead.length === 0">{{ ' ' }}{{ word('nobody') }}</template></p>
        <div v-if="may" class="gaps__ways">
          <UiButton v-for="who in one.instead.slice(0, MOST)" :key="who.id" size="sm" :disabled="busy" @click="$emit('settle', { who: { [one.step]: who.id } })">{{ word('give', { name: name(who) }) }}</UiButton>
          <UiButton size="sm" variant="ghost" :disabled="busy" @click="$emit('settle', { without: [one.step] })">{{ word('without') }}</UiButton>
          <OpenableLink v-if="one.instead.length === 0" class="gaps__way" to="/workforce/employees">{{ word('hire') }}</OpenableLink>
        </div>
      </li>
    </ul>
    <UiButton v-if="may && offered.length > 1" size="sm" :disabled="busy" @click="$emit('settle', { take_instead: true })">{{ word('all') }}</UiButton>
  </template>
</template>

<style scoped>
.fine { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.gaps { margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.gaps li { padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.gaps li:first-child { padding-block-start: 0; }
.gaps li:last-child { border-block-end: 0; }
.gaps h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.gaps p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.gaps .gaps__stops { color: var(--danger-text); }
.gaps__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-2); }
.gaps__way { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
