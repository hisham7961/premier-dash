<script setup>
/*
 * What was handed in or examined under a version of a rule that another version now governs.
 *
 * It stays as it was. A person says whether it stands or has to be corrected, and corrects it
 * themselves: neither answer here moves a figure.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import OptionalSection from '../OptionalSection.vue';
import UiButton from '../../UiButton.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, periodName, said } from '../../../lib/legalDuty.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    mayAnswer: { type: Boolean, default: false },
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const settled = useCompanyResource((signal) => api.settledEarlier(props.within, signal), () => JSON.stringify(props.within));
const rows = computed(() => settled.data.value?.data ?? []);

/** Each answer, and its words on the button. */
const ANSWERS = { left_as_it_was: 'leave', to_be_corrected: 'correctIt' };
const answering = ref(null);

const nameOf = (row) => inLocale((row.now_under ?? row.was_under)?.rule, 'title', locale.value);
const aboutIt = (row) => inOneLine([inLocale(row.entity, 'name', locale.value), periodName(row.period_key, { t, locale: locale.value }), said(row.how, locale.value)], locale.value);
const versions = (row) => (row.was_under && row.now_under
    ? t('legal.source.earlierWas', { was: asWritten(row.was_under.version_label), now: asWritten(row.now_under.version_label) })
    : null);

const form = computed(() => answering.value && {
    title: nameOf(answering.value.row),
    action: t(`legal.source.${ANSWERS[answering.value.answer]}`),
    fields: [{ key: 'note', type: 'long', label: t('legal.source.why'), required: true }],
    send: (body) => api.answerSettled(answering.value.row.id, { answer: answering.value.answer, ...body }),
});
</script>

<template>
  <OptionalSection :title="t('legal.source.earlier')" :subtitle="t('legal.source.earlierIntro')" :resource="settled" :count="rows.length">
    <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5">
      <ul class="settled">
        <li v-for="row in shown" :key="row.id">
          <div class="settled__what">
            <OpenableName v-if="row.link" :to="row.link" class="settled__name"><bdi>{{ nameOf(row) }}</bdi></OpenableName>
            <span v-else class="settled__name"><bdi>{{ nameOf(row) }}</bdi></span>
            <p>{{ isolateFigures(aboutIt(row)) }}</p>
            <p v-if="versions(row)" class="settled__quiet">{{ isolateFigures(versions(row)) }}</p>
          </div>
          <div v-if="mayAnswer" class="settled__acts">
            <UiButton v-for="(words, answer) in ANSWERS" :key="answer" size="sm" @click="answering = { row, answer }">{{ t(`legal.source.${words}`) }}</UiButton>
          </div>
        </li>
      </ul>
    </FirstFew>
    <ActForm v-if="form" open v-bind="form" @close="answering = null" @done="settled.load()" />
  </OptionalSection>
</template>

<style scoped>
.settled { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.settled li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); }
.settled li + li { border-block-start: 1px solid var(--border); }
.settled__what { flex: 1 1 20rem; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.settled__what p { margin: 0; }
.settled__name { font-weight: 500; color: var(--text); text-decoration: none; }
a.settled__name:hover { color: var(--brand-ink); text-decoration: underline; }
.settled__what .settled__quiet { font-size: var(--type-1); color: var(--text-muted); }
.settled__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
