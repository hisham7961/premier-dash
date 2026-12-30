<script setup>
/*
 * What an engagement opens, beside what it leaves closed. Both are said: a list of what is open
 * says nothing about the rest, and the rest is what somebody who hands out access has to know.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** An engagement: `areas`, `opens` and `copies`. */
    terms: { type: Object, required: true },
    /** `meta.choices` of the same answer, which names them. */
    choices: { type: Object, required: true },
    /** For the adviser: the page each open part is read on, by its key. */
    pages: { type: Object, default: () => ({}) },
    /** The engagement is over, so it opens nothing any more. */
    over: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const parts = computed(() => {
    const { areas, opens, copies } = props.terms;

    return [
        ...props.choices.areas.map((one) => ({ key: one.key, name: inLocale(one, 'name', locale.value), open: areas.includes(one.key) })),
        ...props.choices.categories.map((one) => ({ key: one.key, name: inLocale(one, 'name', locale.value), open: opens.includes(one.key) })),
        { key: 'copies', name: t('legal.adviser.copies'), open: copies },
    ];
});
const sides = computed(() => [
    { key: 'open', title: t(props.over ? 'legal.adviser.opened' : 'legal.adviser.opens'), parts: parts.value.filter(({ open }) => open) },
    { key: 'closed', title: t(props.over ? 'legal.adviser.stayedClosed' : 'legal.adviser.staysClosed'), parts: parts.value.filter(({ open }) => !open) },
]);
</script>

<template>
  <div class="scope">
    <section v-for="side in sides" :key="side.key" class="scope__side">
      <h3>{{ side.title }}</h3>
      <ul v-if="side.parts.length > 0">
        <li v-for="part in side.parts" :key="part.key">
          <i class="scope__mark" :class="`scope__mark--${over ? 'was' : side.key}`" aria-hidden="true" />
          <OpenableName v-if="part.open && pages[part.key]" :to="pages[part.key]">{{ part.name }}</OpenableName>
          <span v-else>{{ part.name }}</span>
        </li>
      </ul>
      <p v-else>{{ t('legal.adviser.nothingClosed') }}</p>
    </section>
  </div>
</template>

<style scoped>
.scope { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-5); }
.scope h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-head); color: var(--text-2); }
.scope ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.scope li { display: grid; grid-template-columns: var(--space-4) minmax(0, 1fr); align-items: center; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); }
/* The same marks as in the list of engagements: whole where it may be given, a ring where it stays closed. */
.scope__mark { inline-size: var(--space-4); block-size: var(--space-4); border-radius: var(--corner-pill); background: var(--orchid-hue); }
.scope__mark:is(.scope__mark--closed, .scope__mark--was) { inline-size: var(--space-2); block-size: var(--space-2); justify-self: center; background: none; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.scope a { color: inherit; font-weight: var(--weight-name); text-underline-offset: 3px; }
.scope p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
