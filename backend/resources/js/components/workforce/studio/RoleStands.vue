<script setup>
/* What a role needs and how it stands here: what is there, what lacks, and what this reader may not look up. Nothing is hidden. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import WaysOut from '../shared/WaysOut.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

/** `role` of a beginning or a builder, `here` of a role of the catalogue. */
const props = defineProps({ role: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.role.${key}`, values);
const HOW = { true: ['check', 'there'], false: ['close', 'lacks'], null: ['unknown', 'notKnown'] };
const lines = computed(() => [
    ...(props.role.fits === null ? [] : [{ key: 'fits', there: props.role.fits, says: word(props.role.fits ? 'fits' : 'doesNotFit') }]),
    ...props.role.needs.map((one) => ({ key: one.key, there: one.there, says: word(HOW[String(one.there)][1], { name: inLocale(one, 'name', locale.value) }) })),
    ...props.role.skills.not_ready.map((one) => ({ key: `s-${one.key}`, there: false, says: word('skill', { name: inLocale(one, 'name', locale.value) ?? one.key, why: inLocale(one, 'said', locale.value) ?? '' }), ways: (one.ways ?? []).map((way) => ({ ...way, text: null, text_ar: null })) })),
    ...(props.role.skills.of > 0 && props.role.skills.not_ready.length === 0 ? [{ key: 'skills', there: true, says: word('allReady') }] : []),
]);
</script>

<template>
  <ul class="stands">
    <li v-for="one in lines" :key="one.key" :class="`stands__one--${one.there}`"><UiIcon :name="HOW[String(one.there)][0]" :size="16" /><span>{{ one.says }}<WaysOut :ways="one.ways" /></span></li>
  </ul>
</template>

<style scoped>
.stands { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); line-height: var(--leading-body); }
li { display: grid; grid-template-columns: 16px minmax(0, 1fr); gap: var(--space-2); }
li > :first-child { margin-block-start: var(--space-1); color: var(--text-muted); }
.stands__one--true > :first-child { color: var(--positive-text); }
.stands__one--false > :first-child { color: var(--danger-text); }
</style>
