<script setup>
/*
 * What a legal answer stands on, as the application recorded it while the answer was being made:
 * how far it is settled, whose figures it holds, and what every reading discloses about itself.
 *
 * None of it is the model's. What nothing could establish is said to be not established, because a
 * line left out would read as if there were nothing to say.
 */
import { computed } from 'vue';
import StatusChip from '../StatusChip.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { said } from '../../lib/legalDuty.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The `legal` part of an answer. */
    legal: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const TONES = { grounded: 'positive', uncertain: 'warning', refused: 'neutral' };
const word = (key, values) => t(`assistant.basis.${key}`, values);
const day = (date) => formatDate(date, locale.value);

const names = computed(() => new Map(props.legal.entities.map((entity) => [entity.id, inLocale(entity, 'name', locale.value)])));
const about = computed(() => formatList([...names.value.values()], locale.value));

/** Between several entities, a record says whose it is. */
function called(record) {
    const whose = names.value.size > 1 ? names.value.get(record.legal_entity_id) : null;

    return whose ? word('ofEntity', { what: asWritten(record.label), entity: asWritten(whose) }) : record.label;
}

/** Only an address inside this application is followed. */
const within = (href) => (typeof href === 'string' && href.startsWith('/') && !href.startsWith('//') ? href : null);

function lawOf(version) {
    const dates = version.status !== 'in_force'
        ? word('notInForce')
        : version.in_force_to
            ? word('between', { from: day(version.in_force_from), to: day(version.in_force_to) })
            : version.in_force_from && word('since', { from: day(version.in_force_from) });

    return {
        key: version.version_id,
        text: word('versionLine', { rule: asWritten(inLocale(version, 'title', locale.value) ?? version.rule), version: asWritten(version.version_label) }),
        to: within(version.href),
        note: dates || null,
    };
}

/** The fields of one reading in the order they are read, each as lines or as what its absence means. */
function fieldsOf(reading) {
    const told = reading.disclosure ?? {};
    const lines = (...texts) => texts.filter(Boolean).map((text, at) => ({ key: at, text }));
    const evidence = (told.evidence ?? []).map((record) => ({ key: `${record.kind}:${record.id}`, text: called(record), to: within(record.href), name: true }));
    const more = Math.max(0, (reading.evidence_total ?? 0) - evidence.length);
    const versions = told.source_version ? [told.source_version, ...(told.source_version.also ?? [])] : [];

    return [
        {
            key: 'evidence',
            lines: more > 0 ? [...evidence, { key: 'more', text: tn('assistant.basis.evidenceMore', more, { n: formatNumber(more, { locale: locale.value }) }) }] : evidence,
            none: word('noEvidence'),
        },
        { key: 'version', lines: versions.map(lawOf), none: word('notKnown') },
        { key: 'assumptions', lines: lines(...(told.assumptions ?? []).map((one) => said(one, locale.value))), none: word('noAssumptions') },
        { key: 'applies', lines: lines(said(told.applicability_basis, locale.value)), none: word('notKnown') },
        {
            key: 'freshness',
            lines: lines(
                told.freshness?.law_as_of && word('law', { date: day(told.freshness.law_as_of) }),
                told.freshness?.data_as_of && word('data', { date: day(told.freshness.data_as_of) }),
            ),
            none: word('notKnown'),
        },
        { key: 'uncertainty', lines: lines(said(told.uncertainty, locale.value)), none: word('notKnown') },
        { key: 'missing', lines: lines(said(told.missing_prerequisite, locale.value)), none: word('noMissing') },
    ];
}

const readings = computed(() => props.legal.readings.map((reading) => ({
    key: reading.tool,
    title: said(reading.title, locale.value),
    standing: reading.grounding.state,
    fields: fieldsOf(reading),
})));
</script>

<template>
  <section class="basis">
    <p class="basis__head">
      <StatusChip :tone="TONES[legal.standing] ?? 'neutral'" :label="word(`standing.${legal.standing}`)" />
      <StatusChip v-if="legal.draft" tone="neutral" :label="word('draft')" />
      <bdi v-if="about" class="basis__about">{{ about }}</bdi>
    </p>
    <details v-if="readings.length > 0" class="basis__more">
      <summary>{{ word('title') }}</summary>
      <section v-for="reading in readings" :key="reading.key" class="reading">
        <h4 class="reading__title">
          {{ reading.title }}
          <StatusChip v-if="readings.length > 1" :tone="TONES[reading.standing] ?? 'neutral'" :label="word(`standing.${reading.standing}`)" />
        </h4>
        <dl class="reading__fields">
          <div v-for="field in reading.fields" :key="field.key" class="reading__field">
            <dt>{{ word(field.key) }}</dt>
            <dd>
              <span v-if="field.lines.length === 0" class="quiet">{{ field.none }}</span>
              <ul v-else>
                <li v-for="line in field.lines" :key="line.key">
                  <router-link v-if="line.to" :to="line.to">{{ isolateFigures(line.text) }}</router-link>
                  <bdi v-else-if="line.name">{{ isolateFigures(line.text) }}</bdi>
                  <template v-else>{{ isolateFigures(line.text) }}</template>
                  <span v-if="line.note" class="quiet reading__note">{{ isolateFigures(line.note) }}</span>
                </li>
              </ul>
            </dd>
          </div>
        </dl>
      </section>
      <p v-if="legal.readings_left_out > 0" class="quiet basis__left">
        {{ isolateFigures(tn('assistant.basis.leftOut', legal.readings_left_out, { n: formatNumber(legal.readings_left_out, { locale }) })) }}
      </p>
    </details>
  </section>
</template>

<style scoped>
.basis { display: grid; gap: var(--space-2); padding-block: var(--space-3); border-block: 1px solid var(--border); font-size: var(--type-1); line-height: var(--leading-body); }
.basis__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); margin: 0; }
.basis__about { font-weight: 500; overflow-wrap: anywhere; }
.basis__more summary { cursor: pointer; width: fit-content; color: var(--brand-ink); font-weight: 500; }
.reading { margin-top: var(--space-3); }
.reading__title { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; }
.reading__fields { margin: var(--space-1) 0 0; }
.reading__field {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 5fr);
    gap: var(--space-1) var(--space-3);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.reading__field:last-child { border-block-end: 0; }
.reading__field dt { color: var(--text-muted); }
.reading__field dd { margin: 0; min-width: 0; overflow-wrap: anywhere; }
.reading__field ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.reading__field a { color: var(--brand-ink); text-decoration-line: underline; }
.reading__note { display: block; font-size: var(--type-1); }
.quiet { color: var(--text-muted); }
.basis__left { margin: var(--space-2) 0 0; }
@container (max-width: 26rem) {
    .reading__field { grid-template-columns: minmax(0, 1fr); }
}
</style>
