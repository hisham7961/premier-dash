<script setup>
/*
 * A working somebody kept. Its figures are the ones it was kept with, whatever the books and the
 * rules say now; it is done again from its own steps each time it is opened, and says whether it
 * still comes to them.
 */
import { computed } from 'vue';
import FileNeeds from '../../components/FileNeeds.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RulesBehind from '../../components/legal/tax/RulesBehind.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import WorkingBody from '../../components/legal/tax/WorkingBody.vue';
import WorkingDrawing from '../../components/legal/tax/WorkingDrawing.vue';
import { isolateFigures } from '../../components/figureText.js';
import { exportsApi, taxFigures as api } from '../../api/endpoints.js';
import { useDownload } from '../../composables/useDownload.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { tokenOf } from '../../lib/download.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isDrawn, keptTitle, resultOf } from '../../lib/taxWorking.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('working');
const opened = useResource((signal) => api.opened(id.value, signal), { immediate: true });
const kept = computed(() => opened.data.value.data);
const word = (key, params) => t(`legal.taxWork.working.${key}`, params);

const title = computed(() => (opened.data.value
    ? keptTitle(kept.value, t, locale.value)
    : t('legal.tax.title')));
const company = computed(() => auth.companies.find((one) => one.id === kept.value.company_id)?.name);
const day = (on) => formatDate(on, locale.value);
/** Whose it is, and whose books it was worked out from. */
const about = computed(() => {
    const who = kept.value.legal_entity && asWritten(inLocale(kept.value.legal_entity, 'name', locale.value));

    return company.value ? t(`legal.taxWork.${who ? 'itsBooks' : 'fromBooks'}`, { who, name: asWritten(company.value) }) : who;
});
/** One that had no figure when it was kept leads with why, as it did on the day. */
const none = computed(() => kept.value.working.refused ?? kept.value.working.not_applicable ?? null);
const answer = computed(() => (none.value
    ? { statement: word(kept.value.working.refused ? 'refused' : 'notApplicable'), finding: `${locale.value === 'ar' ? none.value.ar : none.value.en} ${about.value}` }
    : { metric: resultOf(kept.value.working), finding: about.value }));
const moved = computed(() => Object.values(kept.value.again).filter(({ agrees }) => !agrees).length);

const { fetching, download } = useDownload();
const makeWorkpaper = () => download(
    async () => exportsApi.download(tokenOf((await api.makeWorkpaper(id.value)).data.download_url)),
    `tax-workpaper-${id.value}`, 'workpaper',
);
</script>

<template>
  <LegalPage :title="title" :subtitle="word('keptSubtitle')">
    <RecordState :resource="opened" :title="word('notHere')" :body="word('notHereBody')">
      <LeadArea form="step" :rows="isDrawn(kept.working) ? undefined : [150, 120]" :label="word('lead')" v-bind="answer">
        <WorkingDrawing v-if="isDrawn(kept.working)" :working="kept.working" />
        <template #beside="{ grips }">
          <Tile :title="t('legal.taxWork.working.againTitle')" :hue="moved === 0 ? 'sky' : 'coral'" :grips="grips">
            <p class="again">{{ moved === 0 ? word('agrees') : tn('legal.taxWork.working.disagrees', moved, { n: formatNumber(moved, { locale }) }) }}</p>
            <p class="who">{{ isolateFigures(word('keptOn', { on: day(kept.kept_at), name: asWritten(kept.kept_by ?? '') })) }}</p>
          </Tile>
        </template>
        <template #others>
          <Tile v-if="kept.may_export" rank="signal" :title="word('workpaper')">
            <p class="said">{{ word('workpaperBody') }}</p>
            <UiButton class="make" variant="primary" :loading="fetching === 'workpaper'" @click="makeWorkpaper">{{ word('workpaper') }}</UiButton>
          </Tile>
          <Tile v-else :title="word('workpaper')"><FileNeeds :needs="kept.export_needs" /></Tile>
        </template>
      </LeadArea>
      <WorkingBody v-if="none === null" :working="kept.working"><template v-if="kept.rules.length > 0" #margin><RulesBehind :rules="kept.rules" /></template></WorkingBody>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.again { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.who { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.said { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.make { align-self: flex-start; margin-block-start: auto; }
</style>
