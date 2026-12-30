<script setup>
/* What an adviser asked the business for, and what they were answered. The same rows on both sides of it. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import RowList from '../RowList.vue';
import WorkOn from '../work/WorkOn.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName, REQUEST_TONES } from '../../../lib/advice.js';
import { titleOf } from '../../../lib/legalWords.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    requests: { type: Array, required: true },
    entity: { type: Number, required: true },
    /** On the adviser's own pages, where a paper given in answer is among their papers. */
    own: { type: Boolean, default: false },
});
defineEmits(['changed']);

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

/** Who asked is said to the business, and not to the one who did. */
const asked = ({ asked_by: who, asked_of: of, asked_at: at }) => {
    const said = { who: asWritten(who), of: asWritten(of), date: day(at) };
    if (props.own) return t(of ? 'legal.portal.requests.askedOf' : 'legal.portal.requests.askedOn', said);

    return t(of ? 'legal.adviser.askedOf' : 'legal.adviser.askedBy', said);
};

/** The closing of the books that waits for it, by name to whoever may open those. */
const closing = ({ closing: one }) => (one
    ? t('legal.adviser.forClosing', { what: inOneLine([saidIn(one.name, locale.value), asWritten(saidIn(one.books, locale.value))], locale.value) })
    : t('legal.adviser.forAClosing'));

const paperPage = ({ id }) => (props.own
    ? { name: 'legal.portal.papers', query: { entity: props.entity } }
    : { name: 'legal.document', params: { document: id }, query: { entity: props.entity } });

/** Whoever has it, and what they wrote. What the request itself says a line above is not said again under their name. */
const work = ({ work: one, detail, needed_on: needed }) => [{ ...one, asked_by: null, detail: one.detail === detail ? null : one.detail, target_on: one.target_on === needed ? null : one.target_on }];

const rows = computed(() => props.requests.map((request) => ({
    key: request.id,
    id: `request-${request.id}`,
    of: request,
    name: request.title,
    about: [
        `${inLocale(request.kind_label, 'name', locale.value)}. ${asked(request)}`,
        request.about && t('legal.adviser.about', { what: asWritten(recordName(request.about, { t, locale: locale.value })), line: recordLine(request.about, { t, locale: locale.value }) }),
        request.state === 'open' && request.needed_on && {
            text: t('legal.adviser.neededOn', { date: day(request.needed_on) }),
            tone: request.needed_on < today() ? 'danger' : null,
        },
    ],
    quote: request.detail,
    state: inLocale(request.state_label, 'name', locale.value),
    tone: REQUEST_TONES[request.state],
})));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row: { of: request } }">
      <p v-if="request.is_for_a_closing" class="closing">
        <OpenableName v-if="request.closing?.link" :to="request.closing.link">{{ isolateFigures(closing(request)) }}</OpenableName>
        <template v-else>{{ isolateFigures(closing(request)) }}</template>
      </p>
      <div v-if="request.answered_at" class="reply">
        <p class="reply__who">{{ isolateFigures(t('legal.adviser.answeredBy', { who: asWritten(request.answered_by), date: day(request.answered_at) })) }}</p>
        <p v-if="request.answer" class="reply__text"><bdi>{{ request.answer }}</bdi></p>
        <p v-if="request.document">
          <OpenableName :to="paperPage(request.document)"><bdi>{{ titleOf(request.document, locale) ?? t('legal.document.nameWithheld') }}</bdi></OpenableName>
        </p>
      </div>
      <p v-else-if="request.taken_back_because" class="ended">{{ inLocale(request.taken_back_because, 'text', locale) }}</p>
      <WorkOn v-if="request.work" :work="work(request)" bare @changed="$emit('changed')" />
    </template>
    <template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :request="row.of" /></template>
  </RowList>
</template>

<style scoped>
.closing, .ended { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.closing a, .reply a { font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
.reply { margin-block-start: var(--space-2); }
.reply p { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.reply__who { color: var(--text-2); }
.reply__text { padding-inline-start: var(--space-3); color: var(--text); white-space: pre-line; border-inline-start: 2px solid var(--edge); }
</style>
