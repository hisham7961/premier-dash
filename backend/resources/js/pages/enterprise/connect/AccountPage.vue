<script setup>
/*
 * One account of a provider: how it does with the one next step, what is read of it, its readings, the rows that were
 * not taken in, its right and its limits, and what was changed with who did it. What can be done the server says.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import PreviewResult from '../../../components/enterprise/builder/PreviewResult.vue';
import RefusedList from '../../../components/enterprise/connect/RefusedList.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RightAndLimits from '../../../components/enterprise/connect/RightAndLimits.vue';
import RowList from '../../../components/legal/RowList.vue';
import RunList from '../../../components/enterprise/connect/RunList.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import SourcesFound from '../../../components/enterprise/connect/SourcesFound.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StorageOfAnAccount from '../../../components/enterprise/connect/StorageOfAnAccount.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import UiButton from '../../../components/UiButton.vue';
import WordsNobodyKnows from '../../../components/enterprise/connect/WordsNobodyKnows.vue';
import { HEALTH } from '../../../lib/enterprise/connecting.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { opensPart } from '../../../lib/pages.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useConnectedAccountActs } from '../../../composables/useConnectedAccountActs.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.account.${key}`, values);
const route = useRoute();
const router = useRouter();
const number = computed(() => Number(route.params.account));
/** What a source says that nobody described is told to whoever keeps the connection. */
const keepsIt = computed(() => opensPart(useAuthStore().pageOf('enterprise.account'), 'connect'));

const told = useEnterpriseResource(async (ask) => {
    const at = `/accounts/${number.value}`;
    const [account, life, health] = await Promise.all([ask(at), ask(`${at}/life`), ask(`${at}/health`)]);
    // One whose connector is gone still has its account and what it brought.
    const connector = await ask(`/connectors/${account.data.provider.key}`).catch((error) => { if (error.status === 404) return { data: null }; throw error; });

    return { account: account.data, life: life.data, health: health.data, connector: connector.data };
}, { also: () => number.value });
const account = computed(() => told.data.value?.account ?? null);
const life = computed(() => told.data.value?.life ?? null);
const health = computed(() => told.data.value?.health ?? null);
const connector = computed(() => told.data.value?.connector ?? null);

const seen = ref(null);
const dialog = useDialog(() => told.load());
const { acts, isOver } = useConnectedAccountActs({ account, life, connector, dialog, done: () => told.load(), tried: (answer) => { seen.value = answer; } });

const PARTS = ['reading', 'runs', 'refused', 'right', 'changes'];
const part = computed(() => (PARTS.includes(route.query.part) ? route.query.part : 'reading'));
const parts = computed(() => PARTS.map((value) => ({ value, label: word(`parts.${value}`) })));
const partAt = (value) => ({ path: route.path, query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(value === 'reading' ? {} : { part: value }) } });

const given = computed(() => account.value.sources.filter(({ state }) => state === 'given'));
/** Not read yet, so the way there is the whole of what can be done with it. */
const isBeginning = computed(() => ['draft', 'validated', 'authorised', 'tested'].includes(account.value.state));
const facts = computed(() => {
    const its = health.value.evidence;
    const at = (moment) => (moment === null ? null : formatDateTime(moment, locale.value));

    return [
        { key: 'provider', label: word('provider'), value: inLanguage(locale.value, account.value.provider.name, account.value.provider.name_ar), to: `/enterprise/integrations/catalogue/${account.value.provider.key}` },
        { key: 'answered', label: word('answered'), value: at(its.answered_at) ?? word('never'), sentence: true },
        // Whether what belongs to other companies was read, is not known here.
        { key: 'whole', label: word('whole'), value: at(its.whole_at) ?? (its.is_elsewhere ? null : word('never')), sentence: true },
        { key: 'ends', label: word('rightEnds'), value: its.right_ends_at ? formatDate(its.right_ends_at, locale.value) : null, sentence: true },
        { key: 'failing', label: word('failing'), value: at(its.failing_since), sentence: true },
        { key: 'resting', label: word('resting'), value: at(its.resting_until), sentence: true },
    ];
});
/** What leads on where it stands, by the step the server names. */
const LEADS = { renew_the_right: ['renew', 'rotate'], widen_the_right: ['allow_rights', 'rotate', 'renew'], resume: ['resume'], set_budget: ['set_budget'], look_into_the_account: ['find_sources'] };
const lead = computed(() => (LEADS[health.value?.next?.code] ?? []).map((one) => acts.value.find(({ key }) => key === one)).find(Boolean) ?? null);
const nextAt = computed(() => ({ look_at_the_run: 'runs', look_at_what_was_refused: 'refused' }[health.value?.next?.code] ?? null));
const ON_ITS_PART = ['renew', 'rotate', 'take_back_secret', 'allow_rights', 'set_budget', 'move_version', 'back_version', 'take_diagnosis'];
const soon = computed(() => account.value.secrets.find((one) => one.ends_soon) ?? null);
const renew = computed(() => acts.value.find(({ key }) => ['rotate', 'renew'].includes(key)) ?? null);
const heading = computed(() => acts.value.filter(({ key }) => !ON_ITS_PART.includes(key) && key !== lead.value?.key && !(isBeginning.value && ['activate', 'test', 'find_sources'].includes(key))));
const DANGER = ['disconnect', 'retire'];
const FEW = 2;
const changes = computed(() => account.value.changes.map((one, nth) => ({ key: nth, name: inLanguage(locale.value, one.label, one.label_ar), about: [[one.by ? asWritten(one.by) : null, formatDateTime(one.at, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ')] })));
</script>

<template>
  <ResourceState :resource="told" :rows="8" page>
    <EnterprisePage :title="account.name">
      <template #actions>
        <span v-if="heading.length > 0" class="acts">
          <UiButton v-for="act in heading.filter(({ key }) => !DANGER.includes(key)).slice(0, FEW)" :key="act.key" size="sm" @click="act.run">{{ act.label }}</UiButton>
          <details v-if="heading.length > FEW || heading.some(({ key }) => DANGER.includes(key))" class="more">
            <summary>{{ word('act.more') }}</summary>
            <div class="more__all"><UiButton v-for="act in [...heading.filter(({ key }) => !DANGER.includes(key)).slice(FEW), ...heading.filter(({ key }) => DANGER.includes(key))]" :key="act.key" size="sm" variant="ghost" @click="act.run">{{ act.label }}</UiButton></div>
          </details>
        </span>
      </template>

      <section class="now" :aria-label="t('enterprise.center.runs.state')">
        <div class="now__state">
          <StatusChip :tone="HEALTH[health.state.code]" :label="say(health.state, locale)" />
          <p v-if="health.why" class="now__why">{{ say(health.why, locale) }}</p>
          <p v-else-if="account.state_why" class="now__why">{{ inLanguage(locale, account.state_why, account.state_why_ar) }}</p>
        </div>
        <p v-if="health.next" class="now__next">
          <span>{{ word('next') }}: {{ say(health.next, locale) }}</span>
          <OpenableLink v-if="isBeginning" class="go" :to="`/enterprise/integrations/accounts/${account.id}/connect`">{{ word('goOn') }}</OpenableLink>
          <UiButton v-else-if="lead" size="sm" variant="primary" @click="lead.run">{{ lead.label }}</UiButton>
          <router-link v-else-if="nextAt && nextAt !== part" class="go" :to="partAt(nextAt)">{{ word(`parts.${nextAt}`) }}</router-link>
          <OpenableLink v-else-if="health.next.code === 'let_go_on'" class="go" to="/enterprise/settings/stops">{{ t('enterprise.center.pages.stops') }}</OpenableLink>
          <OpenableLink v-else-if="health.next.code === 'turn_on'" class="go" to="/enterprise/settings">{{ t('enterprise.base.pages.settings') }}</OpenableLink>
        </p>
        <FactList :facts="facts" />
      </section>
      <AlertBanner v-if="soon && !isOver && health.why?.code !== 'right_ends_soon'" tone="warning" :title="t('enterprise.center.right.endsOn', { day: formatDate(soon.until, locale) })" :body="t('enterprise.center.right.soon')">
        <template v-if="renew" #actions><UiButton size="sm" @click="renew.run">{{ renew.label }}</UiButton></template>
      </AlertBanner>
      <AlertBanner v-if="isOver" tone="info" :title="word('leaveThere')" :body="say(life.at_the_provider, locale)" />

      <PageSection v-if="seen" :title="t('enterprise.center.steps.tryIt')"><PreviewResult :seen="{ ...seen.page, asked: true }" /></PageSection>

      <StorageOfAnAccount :account="account.id" :life="life" @decided="told.load()" />

      <SegmentedTabs :model-value="part" :options="parts" :aria-label="word('partsLabel')" class="tabs" @update:model-value="router.replace(partAt($event))" />

      <!--
          One sheet with a part for each source, rather than a box of the same size for each: the sources of an account
          belong together and the eye should not have to tell one frame from the next to see that.
      -->
      <template v-if="part === 'reading'">
        <WordsNobodyKnows v-if="keepsIt && !isBeginning" :account="account.id" :is-written="account.origin === 'written'" />
        <Sheet :title="word('parts.reading')">
          <SheetPart v-for="source in given" :key="source.id" :title="source.name" :note="[inLanguage(locale, source.kind_label, source.kind_label_ar), source.company ? inLanguage(locale, source.company.name, source.company.name_ar) : null, source.currency].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')">
            <StreamList :source="source" :refused-at="partAt('refused')" @changed="told.load()" />
          </SheetPart>
          <SheetPart :title="word('sources')"><SourcesFound :sources="account.sources" @changed="told.load()" /></SheetPart>
        </Sheet>
      </template>
      <PageSection v-else-if="part === 'runs'" :title="word('parts.runs')" quiet><RunList :of="{ account: account.id }" /></PageSection>
      <PageSection v-else-if="part === 'refused'" :title="word('parts.refused')" quiet><RefusedList :of="{ account: account.id }" /></PageSection>
      <RightAndLimits v-else-if="part === 'right'" :account="account" :life="life" :health="health" :connector="connector" :acts="acts" />
      <PageSection v-else :title="word('parts.changes')" quiet><RowList :rows="changes" /></PageSection>
      <LegalDialog :dialog="dialog" />
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.more { position: relative; }
.more summary { display: inline-flex; align-items: center; min-height: 32px; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
.more__all { position: absolute; z-index: 5; inset-inline-end: 0; display: grid; justify-items: start; min-width: 13rem; padding: var(--space-2); background: var(--surface-raised); border: 1px solid var(--border-strong); border-radius: var(--radius-lg); box-shadow: 0 6px 20px rgb(0 0 0 / 12%); }
.now { display: grid; gap: var(--space-3); max-width: 60rem; }
.now__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.now__why { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.now__next { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); font-weight: 500; }
.go { color: var(--brand-ink); text-decoration-line: underline; }
.tabs { justify-self: start; max-width: 100%; overflow-x: auto; }
@media (max-width: 560px) { .more__all { inset-inline: 0 auto; } }
</style>
