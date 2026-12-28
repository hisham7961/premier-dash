<script setup>
/*
 * What a file in this layout looks like, made the way a document would be out of figures that are
 * plainly invented. It is asked for again whenever the description has changed.
 */
import { computed, watch } from 'vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import { filingLayouts as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { inLocale } from '../../../lib/bilingual.js';
import { rulerFor } from '../../../lib/formLayout.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const isDescribed = computed(() => props.one.places.length > 0);
const preview = useCompanyResource((signal) => (isDescribed.value ? api.preview(props.one.id, signal) : { data: null }), () => props.one.id);
watch(() => props.one, () => preview.load());

const shown = computed(() => preview.data.value?.data ?? null);
/** What is still wrong with the description, which is no fault of the page's. */
const waits = computed(() => (preview.error.value?.status === 422 ? refusalsOf(preview.error.value, t, locale.value) : []));
/** The positions of a file are counted, so the columns are numbered above it. */
const ruler = computed(() => (props.one.kind === 'fixed' ? rulerFor(shown.value.text) : null));
const said = computed(() => [
    inLocale(shown.value, 'schema_label', locale.value),
    ...shown.value.findings.map((finding) => inLocale(finding, 'message', locale.value)),
].filter(Boolean));
</script>

<template>
  <PageSection :title="t('legal.filing.layouts.preview')" :subtitle="t('legal.filing.layouts.previewNote')">
    <NothingYet v-if="!isDescribed" :text="t('legal.filing.layouts.previewEmpty')" />
    <template v-else-if="waits.length > 0">
      <p class="waits">{{ t('legal.filing.layouts.previewWaits') }}</p>
      <ListNotes :notes="waits" />
    </template>
    <ResourceState v-else :resource="preview" :rows="4">
      <template v-if="shown">
        <div v-if="shown.text !== null" class="file" role="region" tabindex="0" :aria-label="t('legal.filing.layouts.preview')">
          <pre v-if="ruler" dir="ltr" class="file__ruler" aria-hidden="true">{{ ruler }}</pre>
          <pre dir="ltr">{{ shown.text }}</pre>
        </div>
        <div v-else class="file" role="region" tabindex="0" :aria-label="t('legal.filing.layouts.preview')">
          <table dir="ltr">
            <tbody>
              <tr v-for="(row, at) in shown.rows" :key="at">
                <component :is="at === 0 && one.settings.headings ? 'th' : 'td'" v-for="(cell, column) in row" :key="column" :scope="at === 0 && one.settings.headings ? 'col' : null"><bdi>{{ cell }}</bdi></component>
              </tr>
            </tbody>
          </table>
        </div>
        <ListNotes :notes="said" />
      </template>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.waits { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.file { max-height: 460px; overflow: auto; padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.file:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.file pre { width: max-content; min-width: 100%; margin: 0; font-family: var(--font-mono); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text); text-align: start; }
.file .file__ruler { color: var(--text-subtle); }
.file table { border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.file th, .file td { padding: var(--space-1) var(--space-3); border: 1px solid var(--border); background: var(--surface); text-align: start; white-space: nowrap; }
.file th { font-weight: 500; }
</style>
