<script setup>
/*
 * The texts recorded from one source, each with the days it applies, who compared it with the
 * original and whether rules may quote it.
 *
 * One that was accepted is never edited. A later text is recorded beside it and replaces it. How it
 * came out beside the original can be written down at any time: no rule enters into force before.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import DataTable from '../../DataTable.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ReadWords from './ReadWords.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, calledBy } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { sureness } from '../../../lib/legalLaw.js';
import { besideTheWords, choicesOf, comparisonFields, daysCovered, howChecked, picturesIn, TEXT_TONES, textFields } from '../../../lib/legalSources.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    source: { type: Object, required: true },
    /** What a text can be: `{ verification_states, version_kinds }`. */
    meta: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const auth = useAuthStore();

const columns = computed(() => [
    { key: 'text', label: t('legal.source.text'), primary: true, prose: true },
    { key: 'applies', label: t('legal.source.applies') },
    { key: 'status', label: t('legal.source.state'), prose: true },
    { key: 'acts', label: '', align: 'end' },
]);

const words = computed(() => ({ t, tn, locale: locale.value }));
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));

const WAITING = ['draft', 'pending_review'];
/** A text that was refused or taken back is used for nothing, so nobody has to compare it. */
const IN_USE = [...WAITING, 'accepted', 'superseded'];
function actsOn(version) {
    const compared = mayKeep.value && IN_USE.includes(version.status) ? ['compare'] : [];
    if (!auth.can('legal.approve_rules')) return compared;
    if (WAITING.includes(version.status)) return [...compared, 'accept', 'reject'];

    return version.status === 'accepted' ? [...compared, 'withdraw'] : compared;
}
/** Comparing comes before accepting, and is the one thing left to do for a text nobody has compared. */
const weight = (act, version) => ({ accept: 'primary', compare: version.is_verified ? 'ghost' : 'secondary' })[act] ?? 'ghost';

/* ── Reading one ───────────────────────────────────────────────────────────────────────── */

const reading = ref(null);
const canBeRead = (version) => Boolean(version.original_text) || besideTheWords(version, words.value).some(({ key }) => key !== 'found');
const open = (version) => {
    reading.value = {
        title: version.version_label,
        words: version.original_text,
        note: [
            version.confidence && t('legal.source.readBySoSure', { sure: sureness(version.confidence, locale.value) }),
            picturesIn(version, words.value),
        ].filter(Boolean).join(' '),
        parts: besideTheWords(version, words.value),
    };
};

/** A link only for an address a browser opens as a page. */
const opensAt = ({ comparison }) => (/^https?:\/\//i.test(comparison?.compared_with_url ?? '') ? comparison.compared_with_url : null);
const days = (version) => [
    daysCovered(version.effective_from, version.effective_to, words.value),
    version.published_on && t('legal.source.publishedThen', { date: formatDate(version.published_on, locale.value) }),
].filter(Boolean);

/* ── Deciding on one, and recording another ────────────────────────────────────────────── */

const doing = ref(null);
const FIELDS = {
    accept: () => [{ key: 'qualification', type: 'text', wide: true, label: t('legal.source.qualification'), hint: t('legal.source.qualificationHint'), required: true }, { key: 'note', type: 'long', label: t('legal.source.note') }],
    reject: () => [{ key: 'note', type: 'long', label: t('legal.source.note') }],
    withdraw: () => [{ key: 'reason', type: 'long', label: t('legal.source.why'), required: true }],
};

const form = computed(() => {
    const { act, version } = doing.value ?? {};
    if (!act) return null;

    if (act === 'record') {
        return {
            title: t('legal.source.recordText'),
            action: t('legal.source.recordText'),
            said: t('legal.source.recorded'),
            size: 'lg',
            fields: textFields({
                mayCopy: props.source.text_is_permitted,
                authoritative: props.source.is_authoritative,
                states: choicesOf(props.meta.verification_states, locale.value),
                kinds: choicesOf(props.meta.version_kinds, locale.value),
                earlier: props.source.versions.filter(({ status }) => status === 'accepted').map(({ id, version_label: label }) => ({ value: String(id), label })),
            }, words.value),
            send: (body) => api.recordText(props.source.id, body),
        };
    }

    if (act === 'compare') {
        return {
            title: t('legal.source.compareOf', { name: asWritten(version.version_label) }),
            action: t('legal.source.keepComparison'),
            body: t('legal.source.compareBody'),
            said: t('legal.source.comparisonKept'),
            size: 'lg',
            fields: comparisonFields(props.source, words.value),
            send: (body) => api.compare(props.source.id, version.id, body),
        };
    }

    return {
        title: t(`legal.source.${act}Of`, { name: asWritten(version.version_label) }),
        action: t(`legal.source.${act}`),
        body: act === 'reject' ? null : t(`legal.source.${act}Body`),
        danger: act === 'withdraw',
        fields: FIELDS[act](),
        send: (body) => api.decideText(props.source.id, version.id, act, body),
    };
});
</script>

<template>
  <SheetPart :title="t('legal.source.texts')" :note="source.versions.length === 0 ? t('legal.source.textsNone') : null" :flush="source.versions.length > 0">
    <template v-if="mayKeep" #acts>
      <UiButton size="sm" @click="doing = { act: 'record' }">{{ t('legal.source.recordText') }}</UiButton>
    </template>
    <DataTable v-if="source.versions.length > 0" :columns="columns" :rows="source.versions">
      <template #cell-text="{ row }">
        <span class="name"><bdi>{{ row.version_label }}</bdi></span>
        <span class="under">{{ isolateFigures(inOneLine([row.article_section && asWritten(row.article_section), howChecked(row, words)], locale)) }}</span>
        <span v-if="row.comparison?.note" class="under"><bdi>{{ row.comparison.note }}</bdi></span>
        <a v-if="opensAt(row)" class="under" :href="opensAt(row)" target="_blank" rel="noopener noreferrer" dir="ltr">{{ opensAt(row) }}</a>
        <span v-if="picturesIn(row, words)" class="under">{{ isolateFigures(picturesIn(row, words)) }}</span>
        <span v-if="!row.original_text && row.evidence_reference" class="under"><bdi>{{ row.evidence_reference }}</bdi></span>
      </template>
      <template #cell-applies="{ row }">
        <span class="cell">
          {{ isolateFigures(days(row)[0]) }}
          <span v-for="line in days(row).slice(1)" :key="line" class="under">{{ isolateFigures(line) }}</span>
        </span>
      </template>
      <template #cell-status="{ row }">
        <span class="cell">
          <StatusChip :tone="TEXT_TONES[row.status] ?? 'neutral'" :label="said(row.worded.status, locale)" />
          <span v-if="row.request" class="under">{{ isolateFigures(t('legal.source.requestOpen', { name: asWritten(row.request.asked_by), date: formatDate(row.request.asked_at, locale) })) }}</span>
        </span>
      </template>
      <template #cell-acts="{ row }">
        <span class="acts">
          <UiButton v-if="canBeRead(row)" variant="ghost" size="sm" :aria-label="calledBy(t('legal.source.read'), t('legal.source.readOf', { name: row.version_label }), row.version_label)" @click="open(row)">{{ t('legal.source.read') }}</UiButton>
          <UiButton v-for="act in actsOn(row)" :key="act" :variant="weight(act, row)" size="sm" :aria-label="calledBy(t(`legal.source.${act}`), t(`legal.source.${act}Of`, { name: row.version_label }), row.version_label)" @click="doing = { act, version: row }">{{ t(`legal.source.${act}`) }}</UiButton>
        </span>
      </template>
    </DataTable>
    <ReadWords :text="reading" @close="reading = null" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </SheetPart>
</template>

<style scoped>
.name { font-weight: var(--weight-name); }
.cell { display: inline-block; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-2); }
a.under { color: var(--text); text-decoration-line: underline; text-align: start; overflow-wrap: anywhere; }
.acts { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1) var(--space-2); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
