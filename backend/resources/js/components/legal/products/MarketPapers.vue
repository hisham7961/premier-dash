<script setup>
/*
 * Everything on file for one product in one market, in one list whatever kind of paper it is: its registrations, the certificates of the
 * sites it is made at and its safety documents, the one that ends first at the top.
 *
 * The state is said where it is not the usual one. What an approval does not say of its last day is said too, for that is not the same as
 * having none. The kinds of safety evidence that are not on file are named together under the list, and those a rule asks for first.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { paperTone, safetyTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
    /** The form being fetched, by name. */
    opening: { type: String, default: null },
    wide: { type: Number, default: 7 },
});
const { t, locale } = useI18n();
const said = (key, values) => t(`legal.products.file.${key}`, values);
const date = (value) => formatDate(value, locale.value);

const COVERS = { versions_agree: 'coversThis', versions_differ: 'coversOther', version_binding_unknown: 'coversUnknown' };
const covers = (row) => (COVERS[row.matches_the_current_version] ? said(COVERS[row.matches_the_current_version]) : null);

const documents = computed(() => props.file.documents.map((row) => ({
    key: `document-${row.id}`, record: row, name: said(`paperKind.${row.kind}`), under: [row.number, row.standard_reference], by: inLocale(row, 'authority', locale.value) ?? t('legal.shared.notRecorded'),
    ends: row.expires_on, day: row.expires_on ? date(row.expires_on) : row.status === 'approved' ? said('noExpiry') : null, dayIs: said('expiresOn'),
    chip: row.status === 'approved' ? null : { tone: paperTone(row.status), label: said(`paperStatus.${row.status}`) }, says: covers(row),
})));
const certificates = computed(() => props.file.site_certification.certificates.map((row) => ({
    key: `certificate-${row.id}`, name: row.standard_reference ?? t(`legal.products.parties.kind.${row.kind}`), under: [row.number], by: row.issued_by, isWritten: true,
    ends: row.expires_on, day: row.expires_on ? date(row.expires_on) : said('noExpiry'), dayIs: said('expiresOn'),
    chip: row.in_force ? null : { tone: 'danger', label: t('legal.products.parties.notInForce') }, says: row.note,
})));
const safety = computed(() => props.file.safety.filter(({ state }) => state !== 'absent').map((row) => ({
    key: `safety-${row.kind}`, name: said(`safetyKind.${row.kind}`), under: [row.title], by: row.required_by ? said('required') : null,
    ends: row.review_due_on, day: row.review_due_on ? date(row.review_due_on) : null, dayIs: said('reviewDue'),
    chip: row.state === 'held' ? null : { tone: safetyTone(row.state), label: said(`safetyState.${row.state}`) },
    says: row.reviewed_by ? said('reviewedSays', { who: asWritten(row.reviewed_by), on: date(row.reviewed_on) }) : null,
})));
/** What names no last day stands after everything that does. */
const rows = computed(() => [...documents.value, ...certificates.value, ...safety.value].sort((a, b) => (a.ends ?? '9999').localeCompare(b.ends ?? '9999')));

const absent = computed(() => [...props.file.safety.filter(({ state }) => state === 'absent')].sort((a, b) => Number(b.required_by !== null) - Number(a.required_by !== null))
    .map((row) => (row.required_by ? `${said(`safetyKind.${row.kind}`)} (${said('required')})` : said(`safetyKind.${row.kind}`))));
const mayCover = computed(() => certificates.value.length > 0 || props.file.parties.some(({ site }) => site));
/** Why no certificate of a site reaches it, in the server's words, where it is made at one. */
const noCertificate = computed(() => (certificates.value.length === 0 && mayCover.value ? inLocale(props.file.site_certification, 'finding_text', locale.value) : null));
</script>

<template>
  <Tile :title="said('onFile')" :wide="wide">
    <p v-if="documents.length === 0" class="papers__none">{{ said('papersNone') }}</p>
    <ul v-if="rows.length > 0" class="papers">
      <li v-for="row in rows" :key="row.key">
        <p class="papers__name">
          <b><bdi>{{ row.name }}</bdi></b>
          <bdi v-for="part in row.under.filter(Boolean)" :key="part" class="papers__quiet">{{ part }}</bdi>
          <StatusChip v-if="row.chip" :tone="row.chip.tone" :label="row.chip.label" />
        </p>
        <p v-if="row.day" class="papers__day"><span class="papers__quiet">{{ row.ends ? row.dayIs : '' }}</span> <b>{{ row.day }}</b></p>
        <p class="papers__quiet papers__says"><bdi v-if="row.by">{{ row.by }}</bdi> <bdi v-if="row.says">{{ row.says }}</bdi></p>
        <UiButton
          v-if="row.record && acts.mayWrite" size="sm" variant="ghost" class="papers__act" :loading="opening === `paper-${row.record.id}`"
          :aria-label="calledBy(said('changePaper'), row.name)" @click="acts.changePaper(row.record)"
        >{{ said('changePaper') }}</UiButton>
      </li>
    </ul>
    <p v-if="noCertificate" class="papers__none">{{ noCertificate }}</p>
    <p v-if="absent.length > 0" class="papers__none">{{ isolateFigures(said('notHeld', { list: formatList(absent, locale) })) }}</p>
    <template v-if="acts.mayWrite" #foot>
      <div class="papers__adds">
        <UiButton size="sm" :loading="opening === 'paper'" @click="acts.addPaper()">{{ said('addPaper') }}</UiButton>
        <UiButton v-if="mayCover" size="sm" :loading="opening === 'cover'" @click="acts.cover()">{{ said('coverCertificate') }}</UiButton>
        <UiButton size="sm" @click="acts.addSafety()">{{ said('addSafety') }}</UiButton>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.papers { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.papers li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-4); }
.papers p { margin: 0; overflow-wrap: anywhere; }
.papers__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); grid-column: 1 / -1; font-size: var(--type-2); }
.papers b { font-weight: var(--weight-name); }
.papers__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.papers__says { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); grid-column: 1 / -1; }
.papers__day { font-size: var(--type-1); }
.papers__act { grid-column: 1; justify-self: start; margin-inline-start: calc(-1 * var(--space-3)); }
.papers__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.papers + .papers__none, .papers__none + * { margin-block-start: var(--space-4); }
.papers__adds { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@container (min-width: 480px) {
    .papers li { grid-template-columns: minmax(0, 1fr) 11rem 5.5rem; }
    .papers__name { grid-area: 1 / 1; }
    .papers__says { grid-area: 2 / 1; }
    .papers__day { display: grid; grid-area: 1 / 2 / span 2; align-self: start; }
    .papers__act { grid-area: 1 / 3 / span 2; align-self: start; justify-self: end; margin: 0; }
}
</style>
