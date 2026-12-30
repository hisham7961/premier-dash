<script setup>
/*
 * For each country and place: how far it is supported, what is on record, how much of it a person
 * compared with the official text, and who signed for it.
 *
 * Adding a source certifies nothing. A place with nothing on record is unknown, and says so. The word
 * for how far a place is supported is worked out by the server from what is on record, and the
 * highest needs a signature, rules in force and a filing the authority accepted.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import BarePlaces from '../law/BarePlaces.vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    places: { type: Array, required: true },
    /** Every word for how far a place is supported, with what it means, the lowest first. */
    levels: { type: Array, default: () => [] },
    maySign: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();

const columns = computed(() => [
    { key: 'place', label: t('legal.source.place'), primary: true },
    { key: 'support', label: t('legal.source.support') },
    { key: 'on', label: t('legal.source.onRecord') },
    { key: 'compared', label: t('legal.source.compared') },
    { key: 'signature', label: t('legal.source.signature') },
    { key: 'acts', label: '', align: 'end' },
]);
const TONES = { certified: 'positive', lapsed: 'warning', uncertified: 'neutral', unknown: 'neutral' };

const nameOf = (row) => inLocale(row.jurisdiction, 'name', locale.value);
/** A place somebody has to look at comes first: a signature that lapsed or is asked for, a source read too late, a rule on a text nobody compared. */
const needsALook = (row) => row.state.code === 'lapsed' || Boolean(row.request) || row.sources.stale > 0 || row.rules_on_uncompared_texts > 0;
const rows = computed(() => props.places.map((row) => ({ ...row, id: row.jurisdiction.id })).sort((a, b) => needsALook(b) - needsALook(a)));
/** A place with nothing on record is a name among the others like it, not a row that says it four times. */
const isBare = (row) => row.sources.total === 0 && row.support.rule_versions.length === 0 && textsOf(row) === 0 && !row.request && row.state.code === 'unknown';
const onFile = computed(() => rows.value.filter((row) => !isBare(row)));
const bare = computed(() => rows.value.filter(isBare).map(({ jurisdiction }) => jurisdiction));
/** The word nearly every place has earned stands once under them, and a row keeps what earned it. */
const usualLevel = computed(() => theUsual(onFile.value.map(({ support }) => support.level.code)));
const usually = computed(() => {
    const like = onFile.value.find(({ support }) => support.level.code === usualLevel.value);

    return like && t('legal.frame.sameForMost', { name: t('legal.source.support'), value: said(like.support.level, locale.value) });
});
const count = (n) => formatNumber(n, { locale: locale.value });
const onRecord = ({ sources }) => formatList([
    sources.total === 0 ? t('legal.source.noSource') : tn('legal.source.sourcesOf', sources.total),
    sources.stale > 0 ? tn('legal.source.lateOf', sources.stale) : null,
], locale.value);
const textsOf = ({ texts }) => Object.values(texts).reduce((sum, n) => sum + n, 0);

/** What earned the word: the approved rules in force, and the filings the authority said yes to. */
const earnedBy = ({ support }) => (support.rule_versions.length === 0 ? null : formatList([
    tn('legal.source.rulesInForce', support.rule_versions.length),
    support.accepted_filings === 0 ? t('legal.source.noneAccepted') : tn('legal.source.filingsAccepted', support.accepted_filings),
], locale.value));

/** Who signed, and who is asking for the next signature. */
const aboutIt = ({ certification: signed, request }) => [
    signed && t('legal.source.signedBy', { name: asWritten(signed.by), qualification: asWritten(signed.qualification), date: formatDate(signed.at, locale.value) }),
    request && t('legal.source.signAskedBy', { name: asWritten(request.asked_by), date: formatDate(request.asked_at, locale.value) }),
].filter(Boolean);

/** A signature is for texts that were accepted. Where there is none, there is nothing to sign for. */
const mayBeSigned = (row) => props.maySign && ['uncertified', 'lapsed'].includes(row.state.code) && textsOf(row) > row.texts.unknown;

const doing = ref(null);
const form = computed(() => {
    const { act, row } = doing.value ?? {};
    if (!act) return null;

    const note = { key: 'note', type: 'long', label: t('legal.source.note') };

    return act === 'sign' ? {
        title: t('legal.source.signFor', { place: asWritten(nameOf(row)) }),
        action: t('legal.source.sign'),
        body: t('legal.source.signBody'),
        said: t('legal.source.signed'),
        fields: [{ key: 'qualification', type: 'text', wide: true, label: t('legal.source.qualification'), hint: t('legal.source.qualificationHint'), required: true }, note],
        send: (body) => api.sign(row.jurisdiction.id, body),
    } : {
        title: t('legal.source.askToSignFor', { place: asWritten(nameOf(row)) }),
        action: t('legal.source.askToSign'),
        said: t('legal.source.askedToSign'),
        fields: [note],
        send: (body) => api.askToSign(row.jurisdiction.id, body),
    };
});
</script>

<template>
  <PageSection :title="t('legal.source.places')" :subtitle="t('legal.source.placesIntro')" framed>
    <DataTable v-if="onFile.length > 0" :columns="columns" :rows="onFile" :most="8">
      <template #cell-place="{ row }"><bdi>{{ nameOf(row) }}</bdi></template>
      <template #cell-support="{ row }">
        <span class="cell">
          <b class="level" :class="{ 'sr-only': earnedBy(row) && row.support.level.code === usualLevel }">{{ said(row.support.level, locale) }}</b>
          <span v-if="earnedBy(row)" class="under">{{ isolateFigures(earnedBy(row)) }}</span>
        </span>
      </template>
      <template #cell-on="{ row }">{{ isolateFigures(onRecord(row)) }}</template>
      <template #cell-compared="{ row }">
        <span v-if="textsOf(row) > 0" class="cell">
          {{ isolateFigures(t('legal.source.comparedOf', { n: count(row.texts.human_verified), total: count(textsOf(row)) })) }}
          <!-- They stay in force, and somebody has to compare what they rest on. -->
          <span v-if="row.rules_on_uncompared_texts > 0" class="under">{{ isolateFigures(tn('legal.source.rulesUncompared', row.rules_on_uncompared_texts)) }}</span>
        </span>
        <span v-else class="quiet">{{ t('legal.source.noTexts') }}</span>
      </template>
      <template #cell-signature="{ row }">
        <span class="cell">
          <StatusChip :tone="TONES[row.state.code] ?? 'neutral'" :label="said(row.worded.state, locale)" />
          <span v-for="line in aboutIt(row)" :key="line" class="under">{{ isolateFigures(line) }}</span>
        </span>
      </template>
      <template #cell-acts="{ row }">
        <span class="acts">
          <UiButton v-if="mayBeSigned(row) && !row.request" variant="ghost" size="sm" :aria-label="calledBy(t('legal.source.askToSign'), t('legal.source.askToSignFor', { place: nameOf(row) }), nameOf(row))" @click="doing = { act: 'ask', row }">{{ t('legal.source.askToSign') }}</UiButton>
          <UiButton v-if="mayBeSigned(row)" size="sm" :aria-label="calledBy(t('legal.source.sign'), t('legal.source.signFor', { place: nameOf(row) }), nameOf(row))" @click="doing = { act: 'sign', row }">{{ t('legal.source.sign') }}</UiButton>
        </span>
      </template>
    </DataTable>
    <p v-if="usually" class="usually">{{ usually }}</p>
    <div v-if="bare.length > 0" class="bare"><p>{{ said(rows.find(isBare).worded.state, locale) }}</p><BarePlaces :places="bare" /></div>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
  <ExplainNotes :title="t('legal.source.supportMeans')" :notes="levels.map((level) => t('legal.source.supportIs', { word: said(level, locale), means: said(level.means, locale) }))" />
</template>

<style scoped>
/* How far a place is supported is a word of its own weight: a word turns onto a second line where a mark would be cut. */
.level { font-weight: var(--weight-name); color: var(--text); }
.usually { margin: 0; padding: var(--space-3) var(--space-5) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.bare { display: grid; gap: var(--space-2); padding: var(--space-4); }
.bare p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.cell { display: inline-block; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.acts { display: inline-flex; justify-content: flex-end; gap: var(--space-1) var(--space-2); white-space: nowrap; }
@media (max-width: 640px) {
    /* How a place came to be supported is read whole, on a second line where one is too short. */
    .cell { text-align: end; white-space: normal; }
    :deep(.td--second) .cell { text-align: start; }
}
</style>
