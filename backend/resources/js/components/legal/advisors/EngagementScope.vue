<script setup>
/*
 * What an engagement opens, beside what it leaves closed. Both are said: a list of what is open
 * says nothing about the rest, and the rest is what somebody who hands out access has to know.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import UiIcon from '../../UiIcon.vue';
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
    { key: 'open', title: t(props.over ? 'legal.adviser.opened' : 'legal.adviser.opens'), icon: 'check', parts: parts.value.filter(({ open }) => open) },
    { key: 'closed', title: t(props.over ? 'legal.adviser.stayedClosed' : 'legal.adviser.staysClosed'), icon: 'close', parts: parts.value.filter(({ open }) => !open) },
]);
</script>

<template>
  <div class="scope">
    <section v-for="side in sides" :key="side.key" class="scope__side" :class="`scope__side--${side.key}`">
      <h3>{{ side.title }}</h3>
      <ul v-if="side.parts.length > 0">
        <li v-for="part in side.parts" :key="part.key">
          <UiIcon :name="side.icon" :size="14" />
          <OpenableName v-if="part.open && pages[part.key]" :to="pages[part.key]">{{ part.name }}</OpenableName>
          <span v-else>{{ part.name }}</span>
        </li>
      </ul>
      <p v-else>{{ t('legal.adviser.nothingClosed') }}</p>
    </section>
  </div>
</template>

<style scoped>
.scope {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.scope__side { padding: var(--space-4) var(--space-4); }
.scope h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-muted); }
.scope ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.scope li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.scope li > :first-child { margin-block-start: var(--space-1); color: var(--positive-text); }
.scope a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.scope__side--closed li { color: var(--text-muted); }
.scope__side--closed li > :first-child { color: var(--text-muted); }
.scope p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
