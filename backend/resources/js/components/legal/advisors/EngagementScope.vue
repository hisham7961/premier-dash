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
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.scope__side { padding: 14px 16px; }
.scope h3 { margin: 0 0 6px; font-size: 13.5px; font-weight: 600; line-height: 1.6; color: var(--text-muted); }
.scope ul { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
.scope li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 8px; font-size: 14px; line-height: 1.6; color: var(--text); }
.scope li > :first-child { margin-block-start: 5px; color: var(--positive-text); }
.scope a { font-weight: 600; color: var(--brand-ink); }
.scope__side--closed li { color: var(--text-muted); }
.scope__side--closed li > :first-child { color: var(--text-muted); }
.scope p { margin: 0; font-size: 14px; color: var(--text-muted); }
</style>
