<script setup>
/*
 * What a report of harm or a recall asks for: the duties approved rules say it began, and the letters
 * to authorities about it.
 *
 * A letter is opened here with what is on record already. Writing it, approving it, recording that a
 * person handed it in and what became of it are on the letter's own page.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DaysAway from '../DaysAway.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { useAct } from '../../../composables/useAct.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { said, STATUS_TONES } from '../../../lib/legalDuty.js';
import { nameOf, subjectOf } from '../../../lib/legalWords.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer about the report or the recall. */
    record: { type: Object, required: true },
    /** Whether this reader may write to an authority about it. */
    mayWrite: { type: Boolean, default: false },
    /** `(payload) => Promise`: opens the letter, or gives back the one that was not sent yet. */
    prepare: { type: Function, required: true },
});

const { t, locale } = useI18n();
const router = useRouter();
const words = useLegalVocabulary();
words.ensure('letters');
const { busy, refusals, run } = useAct();

const SETTLED = ['compliant', 'not_applicable'];

const here = (key) => t(`legal.products.follows.${key}`);
const duties = computed(() => props.record.duties.map((duty) => ({
    key: duty.id,
    name: inLocale(duty, 'title', locale.value),
    to: duty.link,
    // How far off the day is matters while the duty is open.
    waits: SETTLED.includes(duty.compliance_status) || duty.lifecycle_state === 'closed' ? null : duty.due_on,
    about: [
        inLocale(duty, 'doubt', locale.value),
        t('legal.products.follows.to', { authority: inLocale(duty, 'authority', locale.value) ?? here('noAuthority'), place: inLocale(duty, 'place', locale.value) }),
        duty.form && t('legal.products.follows.form', { form: duty.form }),
        duty.due_on ? t('legal.products.follows.due', { on: formatDate(duty.due_on, locale.value) }) : here('noDay'),
    ],
    state: t(`legal.status.${duty.compliance_status}`),
    tone: STATUS_TONES[duty.compliance_status],
})));

const TONES = { approved: 'info', sent: 'info', received: 'info', accepted: 'positive', rejected: 'danger' };
const letters = computed(() => props.record.letters.map((letter) => ({
    key: letter.id,
    name: subjectOf(letter, locale.value) ?? t('legal.letter.subjectWithheld'),
    to: letter.link,
    about: [
        [t(`legal.letter.direction.${letter.direction}`), nameOf(letter.authority, locale.value) ?? here('namesNobody')].join(locale.value === 'ar' ? '، ' : ', '),
        t('legal.shared.since', { on: formatDate(letter.since, locale.value) }),
    ],
    state: words.label('letters', 'state_labels', letter.state),
    tone: TONES[letter.state] ?? 'neutral',
})));

const write = (duty = null) => run(async () => {
    const { data } = await props.prepare(duty === null ? {} : { duty_id: duty });
    await router.push({ name: 'legal.letter', params: { letter: data.id }, query: { entity: data.legal_entity_id } });
});
</script>

<template>
  <PageSection :title="here('duties')">
    <NothingYet v-if="duties.length === 0" :text="said(record.duties_note, locale)" />
    <template v-else>
      <p v-if="record.duties_note" class="note">{{ said(record.duties_note, locale) }}</p>
      <RowList :rows="duties">
        <template #aside="{ row }"><DaysAway v-if="row.waits" :on="row.waits" /></template>
        <template v-if="mayWrite" #acts="{ row }">
          <UiButton size="sm" :loading="busy" :aria-label="t('legal.products.follows.prepareFor', { duty: row.name })" @click="write(row.key)">{{ here('prepare') }}</UiButton>
        </template>
      </RowList>
    </template>
  </PageSection>

  <PageSection :title="here('letters')" :subtitle="here('lettersNote')">
    <template v-if="mayWrite" #actions>
      <UiButton size="sm" :loading="busy" @click="write()">{{ here(duties.length === 0 ? 'prepare' : 'prepareOther') }}</UiButton>
    </template>
    <RefusalNote :reasons="refusals" />
    <NothingYet v-if="letters.length === 0" :text="here('lettersNone')" />
    <RowList v-else :rows="letters" />
  </PageSection>
</template>

<style scoped>
.note { margin: 0 0 10px; max-width: 46rem; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
