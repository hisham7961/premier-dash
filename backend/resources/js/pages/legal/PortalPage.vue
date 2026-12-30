<script setup>
/*
 * Where an adviser starts. The question they are waited for with stands first, with the way to hand it in; beside it the house they are a
 * guest in and how long that lasts. Then what they asked for beside what came back, and what lies open to them by what it is there for.
 */
import { computed } from 'vue';
import AskedAnswered from '../../components/legal/portal/AskedAnswered.vue';
import AssignedRows from '../../components/legal/advisors/AssignedRows.vue';
import EngagementScope from '../../components/legal/advisors/EngagementScope.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import Gripping from '../../components/layout/Gripping.vue';
import HouseLead from '../../components/legal/portal/HouseLead.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ReviewRows from '../../components/legal/advisors/ReviewRows.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import WantsAnswer from '../../components/legal/portal/WantsAnswer.vue';
import { asWritten, inLocale, inOneLine } from '../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { raising } from '../../components/legal/portal/raising.js';
import { useAct } from '../../composables/useAct.js';
import { useDownload } from '../../composables/useDownload.js';
import { useDialog } from '../../composables/useDialog.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const mine = useMyEngagement();
const start = mine.asks((entity, signal) => api.start(entity, signal));
const held = computed(() => start.data.value?.data ?? null);
const meta = computed(() => start.data.value?.meta ?? null);
const dialog = useDialog(() => start.load());
const act = useAct();
const { fetching, download } = useDownload();

/** The pages that list something. The others are about one record, and are followed to from it. */
const LISTS = new Set([
    'legal.status', 'legal.calendar', 'legal.filings', 'legal.taxPosition', 'legal.taxRegistrations', 'legal.thresholds', 'legal.documents', 'legal.correspondence',
    'legal.entities', 'legal.governance', 'legal.risks', 'legal.cases', 'legal.rules', 'legal.portal.reports',
]);

const day = (value) => formatDate(value, locale.value);

/** What was answered comes before what still waits for the business: it is the adviser's to read. */
const requests = computed(() => [...held.value.requests].sort((a, b) => (b.state === 'answered') - (a.state === 'answered')));
const close = async (request) => { if (await act.run(() => api.close(mine.entityId.value, request.id))) start.load(); };

/** The page of the center each part leads to: the first of it that is open to them. */
const pages = computed(() => Object.fromEntries(Object.entries(mine.engagement.value?.open_pages ?? {})
    .map(([area, names]) => [area, names.find((page) => LISTS.has(page))])
    .filter(([, page]) => page !== undefined)
    .map(([area, page]) => [area, { name: page, query: { entity: mine.entityId.value } }])));

/** What lies open, by what it is there for: what goes with a question, what was handed over to be read, and the pages about the whole entity. */
const KINDS = { document: 'handed', report: 'handed', data_room: 'handed', register: 'whole' };
const groups = computed(() => [['handed', t('legal.portal.open.handed')], ['record', t('legal.portal.open.record')], ['whole', t('legal.portal.open.whole')]]
    .map(([key, name]) => ({ key, name, given: held.value.assigned.filter((one) => (KINDS[one.kind] ?? 'record') === key) }))
    .filter(({ given }) => given.length > 0));

/** What a signature waits for all the same, where they have a licence on record. */
const cannotSign = computed(() => held.value.cannot_sign.map((one) => inLocale(one, 'text', locale.value)));
const signature = computed(() => {
    const one = held.value.signs_as;
    if (one === null) return null;

    return [
        { key: 'body', label: t('legal.adviser.licence.body'), value: inLocale(one, 'body', locale.value) },
        { key: 'number', label: t('legal.adviser.licence.numberLabel'), value: one.number, mono: true },
        { key: 'until', label: t('legal.adviser.licence.until'), value: one.valid_until && day(one.valid_until) },
        { key: 'shown', label: t('legal.portal.sign.shownTo'), value: one.attested_by && t('legal.adviser.byOn', { who: asWritten(one.attested_by), at: day(one.attested_at) }), sentence: true },
    ];
});
const signsAs = computed(() => signature.value && inOneLine([inLocale(held.value.signs_as, 'body', locale.value), held.value.signs_as.number], locale.value));
const scoped = computed(() => {
    const { areas, opens, copies } = held.value;
    const open = areas.length + opens.length + (copies ? 1 : 0);
    const all = meta.value.choices.areas.length + meta.value.choices.categories.length + 1;

    return t('legal.portal.scopeCount', { open: formatNumber(open, { locale: locale.value }), closed: formatNumber(all - open, { locale: locale.value }) });
});
</script>

<template>
  <PortalFrame :title="t('legal.portal.title')" :mine="mine" :resource="start" form="step" says-whose>
    <template #actions>
      <UiButton variant="secondary" :loading="dialog.opening.value !== null" @click="dialog.ask(raising({ t, locale, entity: mine.entityId.value }))">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <Gripping form="step" beside-first>
      <template #lead="{ grips }"><HouseLead :held="held" :grips="grips" /></template>
      <template v-if="held.reviews.length > 0" #beside="{ grips }"><WantsAnswer :review="held.reviews[0]" :entity="mine.entityId.value" :grips="grips" /></template>
      <Tile v-if="held.reviews.length > 1" :title="t('legal.portal.wants.then')" :wide="12"><div class="flat"><ReviewRows :reviews="held.reviews.slice(1)" :entity="mine.entityId.value" own /></div></Tile>
    </Gripping>

    <TileGrid>
      <Tile v-if="cannotSign.length > 0" hue="amber" :title="t('legal.portal.cannotSign')" :wide="12"><p v-for="line in cannotSign" :key="line" class="says">{{ line }}</p></Tile>

      <Tile v-if="requests.length > 0" :title="t('legal.portal.requests.title')" :wide="12">
        <AskedAnswered :requests="requests" :entity="mine.entityId.value">
          <template #acts="{ request }">
            <UiButton v-if="request.may_close" size="sm" variant="ghost" :disabled="act.busy.value" @click="close(request)">{{ t('legal.portal.requests.close') }}</UiButton>
          </template>
        </AskedAnswered>
        <RefusalNote :reasons="act.refusals.value" />
      </Tile>

      <Tile :title="t('legal.portal.assigned.title')" :wide="12">
        <p class="says">{{ t('legal.portal.assigned.body') }}</p>
        <NothingYet v-if="held.assigned.length === 0" stays :text="t('legal.portal.assigned.nothing')" />
        <div v-else class="open">
          <section v-for="group in groups" :key="group.key">
            <h3>{{ group.name }}</h3>
            <AssignedRows :given="group.given" :among="held.assigned" own :says-usual="false">
              <template #acts="{ given }">
                <UiButton v-if="given.kind === 'report' && given.copies" size="sm" variant="secondary" :loading="fetching === given.id" @click="download(() => api.reportFile(mine.entityId.value, given.subject_id), inLocale(given, 'title', locale), given.id)">{{ t('legal.portal.papers.take') }}</UiButton>
              </template>
            </AssignedRows>
          </section>
        </div>
        <AssignedRows v-if="held.assigned.length > 0" :given="[]" :among="held.assigned" own />
      </Tile>
    </TileGrid>

    <div class="folds">
      <FoldedPart :label="t('legal.portal.scope')" :says="scoped">
        <p class="says">{{ t('legal.portal.scopeBody') }}</p>
        <EngagementScope :terms="held" :choices="meta.choices" :pages="pages" />
      </FoldedPart>
      <FoldedPart :label="t('legal.portal.sign.title')" :says="signsAs ?? t('legal.portal.sign.none')">
        <template v-if="signature"><p class="says">{{ t('legal.portal.sign.body') }}</p><FactList :facts="signature" /></template>
        <p v-else class="says">{{ inLocale(meta.verdicts, 'text', locale) }}</p>
      </FoldedPart>
    </div>
    <p v-if="held.reviews.length > 0" class="says">{{ inLocale(meta.verdicts, 'text', locale) }}</p>

    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
.says { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.open { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-5) var(--space-6); margin-block: var(--space-4); }
.open h3 { margin: 0 0 var(--space-3); padding-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); border-block-end: 1px solid var(--edge); }
.folds { display: grid; gap: var(--space-3); }
</style>
