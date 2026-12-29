<script setup>
/* The file a closing is handed to an auditor in, and every one made so far. */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useDownload } from '../../../composables/useDownload.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { fileSize } from '../../../lib/closing.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const { fetching, download } = useDownload();
const { busy, refusals, run } = useAct();

const list = useCompanyResource((signal) => api.packages(props.one.id, signal), () => props.one.id);
const answer = computed(() => list.data.value?.data ?? { may_be_made: [], packages: [] });

const label = (row) => inLocale(row, 'label', locale.value);
/** Which version of the period its figures are, once there has been more than one. */
const named = (row) => (row.version && props.one.version > 1
    ? t('legal.closing.packages.ofVersion', { what: asWritten(label(row)), n: formatNumber(row.version, { locale: locale.value }) })
    : label(row));
const ready = computed(() => answer.value.may_be_made.filter(({ problems }) => problems.length === 0));
/** Why one of them cannot be made. A close of a month is no annual report, and nobody has to be told that. */
const notes = computed(() => answer.value.may_be_made
    .filter(({ problems }) => problems.length > 0 && !problems.includes('not_a_year'))
    .map((row) => t('legal.closing.packages.not', { what: label(row), why: row.details.map((why) => why[locale.value] ?? why.en).join(' ') })));

const rows = computed(() => answer.value.packages.map((row) => ({
    key: row.id,
    row,
    name: named(row),
    about: [
        t('legal.closing.packages.made', { name: asWritten(row.made_by), date: formatDateTime(row.made_at, locale.value), language: t(`legal.closing.packages.inLanguage.${row.language}`), size: fileSize(row.bytes, locale.value) ?? '' }),
        inLocale(row, 'overtaken_because', locale.value),
        row.stands && !row.made_from_approved_figures && t('legal.closing.packages.unapproved'),
        !row.kept && t('legal.closing.packages.gone'),
        row.withheld && [t('legal.closing.packages.withheld'), saidIn(row.withheld_because, locale.value)].filter(Boolean).join('. '),
    ],
    state: t(row.stands ? 'legal.closing.packages.stands' : 'legal.closing.packages.overtaken'),
    tone: row.stands ? 'positive' : 'warning',
})));

async function make(kind) {
    if (await run(() => api.makePackage(props.one.id, kind))) list.load();
}
</script>

<template>
  <Tile :title="t('legal.closing.packages.title')" :wide="5">
    <ResourceState :resource="list" :rows="2">
      <div class="packages">
        <NothingYet v-if="rows.length === 0" :text="t('legal.closing.packages.none')" />
        <RowList bare v-else :rows="rows">
          <template #acts="{ row: { row } }">
            <UiButton v-if="row.download_url" variant="secondary" size="sm" :loading="fetching === row.id" @click="download(() => api.package(row.id), `${row.kind}.zip`, row.id)">{{ t('legal.closing.packages.download') }}</UiButton>
          </template>
        </RowList>
        <ListNotes :notes="notes" />
        <RefusalNote :reasons="refusals" />
        <div v-if="ready.length > 0" class="acts">
          <UiButton v-for="kind in ready" :key="kind.kind" variant="secondary" :loading="busy" @click="make(kind.kind)">{{ t(`legal.closing.packages.make.${kind.kind}`) }}</UiButton>
        </div>
      </div>
    </ResourceState>
    <NoteLine class="note-foot" :notes="[t('legal.closing.packages.note')]" />
  </Tile>
</template>

<style scoped>
.packages { display: grid; gap: var(--space-3); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
