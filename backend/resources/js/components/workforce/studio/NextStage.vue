<script setup>
/*
 * What comes next for a version: the one act that takes it on, or what is still in its way, where that is mended and
 * who can settle it. And how far it has come, from what is on record and from nothing else.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { stepOf } from '../../../lib/workforce/studio.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET versions/{v}/builder`. */
    told: { type: Object, required: true },
    opening: { type: String, default: null },
    /** The steps can be written in here, so that what is missing leads to its question. */
    writes: { type: Boolean, default: false },
});
defineEmits(['move', 'step']);

/** What is settled in the Academy, where an employee is tried and its answers are read. */
const TESTS = ['not_tested', 'tests_not_passed'];

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.next.${key}`, values);
const next = computed(() => props.told.next);
const way = computed(() => next.value?.in_the_way ?? []);
const rights = computed(() => formatList((next.value?.takes ?? []).map((one) => inLocale(one, 'name', locale.value)), locale.value));
const named = computed(() => (next.value?.to === 'approved' ? props.told.approved_by?.named ?? [] : []));
const refuses = computed(() => props.told.version.may.includes('refused'));
</script>

<template>
  <section class="next" :aria-label="word('title')">
    <ol class="next__way">
      <li v-for="one in told.way" :key="one.key" :class="{ 'next__done': one.done }"><UiIcon :name="one.done ? 'check' : 'free'" :size="14" /><span>{{ inLocale(one, 'name', locale) }}<small v-if="one.done && one.at">{{ formatDate(one.at, locale) }}</small><span class="sr-only">{{ word(one.done ? 'done' : 'notDone') }}</span></span></li>
    </ol>
    <template v-if="next">
      <h2>{{ word(way.length > 0 ? 'before' : 'ready', { what: word(`to.${next.to}`) }) }}</h2>
      <ul v-if="way.length > 0" class="next__lacks">
        <li v-for="one in way" :key="one.code">
          <span>{{ saidIn(one, locale) }}</span>
          <button v-if="writes && stepOf(told.steps, one.code)" type="button" :aria-label="`${word('mend')}: ${saidIn(one, locale)}`" @click="$emit('step', stepOf(told.steps, one.code))">{{ word('mend') }}</button>
          <OpenableLink v-else-if="TESTS.includes(one.code)" :to="`/workforce/academy/employees/${told.employee.id}`">{{ word('tests') }}</OpenableLink>
        </li>
      </ul>
      <p v-if="!next.you_may" class="next__who">{{ word('whoMay', { rights }) }}</p>
      <template v-if="next.to === 'approved' && told.approved_by">
        <p class="next__who">{{ word(named.length > 0 ? 'fieldNamed' : 'fieldOpen', { field: inLocale(told.approved_by.field, 'name', locale) }) }}</p>
        <ul v-if="named.length > 0" class="next__named"><li v-for="one in named" :key="one.id"><WhoLine :who="{ ...one, being: 'human', id: `u${one.id}` }" :size="28" /></li></ul>
      </template>
      <div class="next__acts">
        <UiButton v-if="next.you_may && way.length === 0 && (next.to !== 'approved' || told.version.may.includes('approved'))" variant="primary" :loading="opening === `${next.to} ${told.employee.id}`" @click="$emit('move', next)">{{ t(`workforce.studio.acts.${next.to}.act`) }}</UiButton>
        <UiButton v-if="refuses" @click="$emit('move', { to: 'refused', of: 'version' })">{{ t('workforce.studio.acts.refused.act') }}</UiButton>
        <slot />
      </div>
    </template>
    <template v-else><h2>{{ word(`over.${['approved', 'replaced', 'refused'].includes(told.version.state) ? told.version.state : 'other'}`) }}</h2><div class="next__acts"><slot /></div></template>
  </section>
</template>

<style scoped>
.next { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-5); border-radius: var(--radius-lg); background: var(--surface); }
.next h2 { margin: 0; font-size: var(--type-3); font-weight: 500; line-height: var(--leading-body); }
.next__way { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: 0; padding: 0 0 var(--space-3); list-style: none; border-block-end: 1px solid var(--border); font-size: var(--type-1); color: var(--text-muted); }
.next__way li { display: flex; align-items: flex-start; gap: var(--space-2); line-height: var(--leading-body); }
.next__way li > :first-child { margin-block-start: var(--space-1); }
.next__way small { display: block; font-size: var(--type-0); }
.next__done { color: var(--text); font-weight: 500; }
.next__done small { font-weight: 400; color: var(--text-muted); }
.next__done > :first-child { color: var(--positive-text); }
.next__lacks { margin: 0; padding: 0; list-style: none; display: grid; gap: var(--space-2); line-height: var(--leading-body); }
.next__lacks li { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); align-items: baseline; }
.next__lacks button, .next__lacks a { min-height: 32px; display: inline-flex; align-items: center; padding: 0; border: 0; background: none; color: var(--brand-ink); text-decoration-line: underline; font: inherit; font-weight: 500; cursor: pointer; }
.next__lacks :is(button, a):hover { text-decoration: underline; }
.next__who { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.next__named { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); }
.next__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.next__acts:empty { display: none; }
</style>
