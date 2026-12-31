<script setup>
/*
 * The subjects nobody has recorded anything about, in one line of names. That nothing is on record
 * is not that nothing is asked, and the heading over them says so.
 */
import { useRouter } from 'vue-router';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../RefusalNote.vue';
import { legalPacks as api } from '../../../api/endpoints.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, code }` */
    place: { type: Object, required: true },
    subjects: { type: Array, required: true },
    mayBegin: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const router = useRouter();
const { busy, refusals, run } = useAct();

const pageOf = (pack) => ({ name: 'legal.pack', params: { pack } });

/** One without a pack gets one, empty, under the name of its subject. */
const begin = (subject) => run(async () => {
    const { data } = await api.open({
        jurisdiction_id: props.place.id,
        topic: subject.topic,
        code: `${props.place.code}.${subject.topic}`,
        title: subject.name.en,
        title_ar: subject.name.ar,
    });
    router.push(pageOf(data.id));
});
</script>

<template>
  <ul class="subjects">
    <li v-for="subject in subjects" :key="subject.topic">
      <OpenableName v-if="subject.pack_id" :to="pageOf(subject.pack_id)">{{ said(subject.name, locale) }}</OpenableName>
      <button v-else-if="mayBegin" type="button" :disabled="busy" @click="begin(subject)">{{ said(subject.name, locale) }}</button>
      <span v-else>{{ said(subject.name, locale) }}</span>
    </li>
  </ul>
  <p v-if="mayBegin" class="hint">{{ t('legal.place.beginHint') }}</p>
  <RefusalNote :reasons="refusals" />
</template>

<style scoped>
.subjects { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.subjects li > * {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: var(--space-1) var(--space-3);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    text-align: start;
    text-decoration: none;
    background: transparent;
    border: 1px dashed var(--border-strong);
    border-radius: var(--radius-md);
}
.subjects a, .subjects button { color: var(--brand-ink); cursor: pointer; }
.subjects a:hover, .subjects button:hover { background: var(--surface-sunken); border-style: solid; }
.hint { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
