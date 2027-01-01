<script setup>
/*
 * The companies somebody chose beside one another. How healthy each is leads, what waits for a decision and what went wrong stand beside it; then
 * what every part of the center says of them, who each is and what its profile lacks, and where they meet.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CommonGround from '../../../components/strategy/group/CommonGround.vue';
import CompaniesBeside from '../../../components/strategy/group/CompaniesBeside.vue';
import CompaniesCounted from '../../../components/strategy/group/CompaniesCounted.vue';
import CompaniesHealth from '../../../components/strategy/group/CompaniesHealth.vue';
import CompaniesWait from '../../../components/strategy/group/CompaniesWait.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import GroupNotes from '../../../components/strategy/group/GroupNotes.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WhoTheyAre from '../../../components/strategy/group/WhoTheyAre.vue';
import { callsBy } from '../../../lib/strategy/group.js';
import { exportsApi } from '../../../api/endpoints.js';
import { tokenOf } from '../../../lib/download.js';
import { healthsOf, incidentsIn, isLed, laidByMatter, numberOf, waitingIn } from '../../../lib/strategy/standing.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const word = (key) => t(`strategy.group.portfolio.${key}`);

const overview = useStrategyResource((ask) => ask('/overview'));
const ground = useStrategyResource((ask) => ask('/ground'));
const scope = computed(() => overview.data.value?.scope ?? ground.data.value?.scope ?? null);
const forms = useGroupForms(() => scope.value, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
const writes = computed(() => auth.can('strategy.prepare'));
/** Something two companies do together rests on figures of both. */
const joins = computed(() => writes.value && auth.can('strategy.view_finance'));

const called = computed(() => callsBy(scope.value, locale.value));
const companies = computed(() => overview.data.value?.data.companies ?? []);
const lines = computed(() => overview.data.value?.data.lines ?? []);
const healths = computed(() => healthsOf(lines.value, companies.value));
const waiting = computed(() => waitingIn(lines.value));
const incidents = computed(() => incidentsIn(lines.value));
/** Without a health to lead, all of it is told by the grid and nothing is taken out of it. */
const leads = computed(() => healths.value.length > 0);
const laid = computed(() => laidByMatter(lines.value, (key) => leads.value && isLed(key)));
/** Whether a decision is there that this reader may take. */
const mayDecide = computed(() => auth.can('strategy.approve') && (waiting.value.decisions?.of ?? []).some((of) => numberOf(of) > 0));

const { fetching, download } = useDownload();
const narrow = useNarrow('row');
const mayKeep = computed(() => writes.value && scope.value?.companies.length > 1);
const mayTake = computed(() => ['strategy.view_finance', 'strategy.export', 'reports.export'].every((one) => auth.can(one)));
const file = useDialog(({ file: made }) => download(() => exportsApi.download(tokenOf(made.download_url)), `${t('strategy.group.pages.portfolio')}.${made.format}`, 'file'));
const take = () => file.ask({
    title: word('fileTitle'), body: word('fileBody'), action: word('fileAct'), held: { format: 'xlsx' },
    fields: [{ key: 'format', type: 'choice', label: word('format'), required: true, options: ['xlsx', 'csv', 'pdf'].map((value) => ({ value, label: word(`formats.${value}`) })) }],
    send: async (body) => ({ file: (await center.post('/export', body)).data }),
});
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.portfolio')" :subtitle="word('subtitle')">
    <template v-if="!narrow" #actions>
      <UiButton v-if="mayTake" :loading="fetching === 'file'" @click="take">{{ word('file') }}</UiButton>
      <UiButton v-if="mayKeep" @click="forms.begin('selection')">{{ word('keep') }}</UiButton>
    </template>
    <!-- In a hand both acts stand behind one mark at the end of the parts, so that the first figure begins a row sooner. -->
    <GroupHead v-if="narrow && (mayTake || mayKeep)">
      <DropMenu class="acts" look="round" :label="t('strategy.parts.decision.more')">
        <template #opener><UiIcon name="more" :size="20" /></template>
        <template #default="{ close }">
          <button v-if="mayTake" type="button" :disabled="fetching === 'file'" @click="close(); take()">{{ word('file') }}</button>
          <button v-if="mayKeep" type="button" @click="close(); forms.begin('selection')">{{ word('keep') }}</button>
        </template>
      </DropMenu>
    </GroupHead>
    <GroupHead v-else />
    <ResourceState :resource="overview" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :wide="8" :rows="[230, 170]" @retry="again" /></template>
      <template v-if="lines.length > 0">
        <Gripping v-if="leads" form="step" :wide="8" :rows="[230, 170]">
          <template #lead="{ grips }"><Tile rank="lead" :title="word('health')" :wide="12" :grips="grips"><CompaniesHealth :healths="healths" :called="called" :planned="companies.filter((one) => one.is_planned).map(({ id }) => id)" /></Tile></template>
          <template v-if="waiting.decisions || waiting.asked" #beside="{ grips }"><Tile v-bind="onSignal(mayDecide)" :title="sentenceOf((waiting.decisions ?? waiting.asked).title, locale)" :wide="12" :grips="grips"><CompaniesWait v-bind="waiting" :called="called" /></Tile></template>
          <Tile v-if="incidents" hue="coral" :title="sentenceOf(incidents.title, locale)" :wide="12"><CompaniesCounted :line="incidents" :called="called" /></Tile>
        </Gripping>
        <GroupNotes :scope="scope" />
        <CenterRegion v-if="laid.matters.length > 0 || laid.nought.length > 0 || laid.unknown.length > 0" :title="word('beside')"><CompaniesBeside :laid="laid" :companies="companies.map((one) => ({ ...one, name: called(one.id) }))" /></CenterRegion>
      </template>
      <template v-else><NothingYet :text="t('strategy.group.lines.none')" /><GroupNotes :scope="scope" /></template>
      <CenterRegion v-if="companies.length > 0" :title="t('strategy.group.lines.who')"><WhoTheyAre :companies="companies" :called="called" /></CenterRegion>
    </ResourceState>
    <!-- Who was left out is known of the other answer too, where the first does not come. -->
    <GroupNotes v-if="!overview.data.value" :scope="scope" />
    <CenterRegion :title="word('ground')" :subtitle="word('groundNote')" :resource="ground">
      <template #default="{ answer }"><CommonGround :ground="answer.data" :called="called" :writes="joins" @together="(held) => forms.begin('collaboration', held)" /></template>
    </CenterRegion>
    <LegalDialog :dialog="forms.dialog" />
    <LegalDialog :dialog="file" />
  </StrategyPage>
</template>

<style scoped>
/* The mark stands in the row of the parts and takes no height of its own. */
.acts { z-index: 1; display: grid; place-content: end; block-size: 0; margin-block-start: calc(-1 * var(--space-3)); }
</style>
