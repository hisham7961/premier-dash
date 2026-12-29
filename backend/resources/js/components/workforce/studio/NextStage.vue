<script setup>
/*
 * What comes next for a version: the one act that takes it on, or what is still in its way, where that is mended and
 * who can settle it. It lies on the signal where the reader can do something about it. Under it how far it has come, from what is on
 * record and from nothing else.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import Piece from '../../layout/Piece.vue';
import Stations from '../../marks/Stations.vue';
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
/** Something here is for the reader: the next act, or a line that is mended in this very paper. */
const isYours = computed(() => Boolean(next.value) && ((next.value.you_may && way.value.length === 0) || props.writes));
const stops = computed(() => {
    const now = props.told.way.findIndex(({ done }) => !done);

    return props.told.way.map((one, n) => ({ key: one.key, name: inLocale(one, 'name', locale.value), state: one.done ? 'done' : n === now && next.value ? 'now' : 'ahead', stateName: null, when: one.done && one.at ? formatDate(one.at, locale.value) : null }));
});
const refuses = computed(() => props.told.version.may.includes('refused'));
</script>

<template>
  <section class="next" :aria-label="word('title')">
    <Piece class="next__act" :hue="isYours ? 'lime' : null" :class="{ 'on-signal': isYours }">
      <template v-if="next">
        <h2>{{ word(way.length > 0 ? 'before' : 'ready', { what: word(`to.${next.to}`) }) }}</h2>
        <ul v-if="way.length > 0" class="next__lacks">
          <li v-for="one in way" :key="one.code">
            <span>{{ saidIn(one, locale) }}</span>
            <UiButton v-if="writes && stepOf(told.steps, one.code)" size="sm" :aria-label="`${word('mend')}: ${saidIn(one, locale)}`" @click="$emit('step', stepOf(told.steps, one.code))">{{ word('mend') }}</UiButton>
            <OpenableLink v-else-if="TESTS.includes(one.code)" :to="`/workforce/academy/employees/${told.employee.id}`">{{ word('tests') }}</OpenableLink>
          </li>
        </ul>
        <p v-if="!next.you_may" class="next__who">{{ word('whoMay', { rights }) }}</p>
        <div v-if="next.to === 'approved' && told.approved_by" class="next__field">
          <p>{{ word(named.length > 0 ? 'fieldNamed' : 'fieldOpen', { field: inLocale(told.approved_by.field, 'name', locale) }) }}</p>
          <ul v-if="named.length > 0"><li v-for="one in named" :key="one.id"><WhoLine :who="{ ...one, being: 'human', id: `u${one.id}` }" :size="28" /></li></ul>
        </div>
        <div class="next__acts">
          <UiButton v-if="next.you_may && way.length === 0 && (next.to !== 'approved' || told.version.may.includes('approved'))" variant="primary" :loading="opening === `${next.to} ${told.employee.id}`" @click="$emit('move', next)">{{ t(`workforce.studio.acts.${next.to}.act`) }}</UiButton>
          <UiButton v-if="refuses" @click="$emit('move', { to: 'refused', of: 'version' })">{{ t('workforce.studio.acts.refused.act') }}</UiButton>
          <slot />
        </div>
      </template>
      <template v-else><h2>{{ word(`over.${['approved', 'replaced', 'refused'].includes(told.version.state) ? told.version.state : 'other'}`) }}</h2><div class="next__acts"><slot /></div></template>
    </Piece>
    <Piece class="next__way"><Stations :items="stops" :label="t('workforce.studio.waits')" /></Piece>
  </section>
</template>

<style scoped>
.next { display: grid; gap: var(--frame-gap); }
.next :is(h2, p, ul) { margin: 0; line-height: var(--leading-body); }
.next ul { padding: 0; list-style: none; }
.next__act { display: grid; justify-items: start; gap: var(--space-4); padding: var(--space-5) var(--space-6); }
.next h2 { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next__lacks { display: grid; gap: var(--space-2); font-size: var(--type-2); }
.next__lacks li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); align-items: center; }
.next__lacks a { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; }
.next__who, .next__field { font-size: var(--type-1); color: var(--text-2); }
.next__field ul { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); margin-block-start: var(--space-2); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.next__acts:empty { display: none; }
.next__way { display: grid; align-content: center; padding: var(--space-5) var(--space-4) var(--space-4); }
/* In a very wide window one act needs no more than a third, and the way it is a step on stands beside it. What is missing wants the whole width for its sentences. */
@media (min-width: 1760px) { .next:not(:has(.next__lacks, .next__field)) { grid-template-columns: minmax(280px, 4fr) minmax(0, 9fr); } }
</style>
