<script setup>
/*
 * One account of a provider: does it answer, and what passes through it?
 *
 * Its state leads in a word, over a thread for each kind of data that was chosen: what came whole runs through, what is late, broke
 * off or is stopped is seen to be. One that is still being connected shows its way there in place of the threads. Beside it stands
 * the one next step, on lime where this reader can take it, and whose right it is read with. Under them each source stands with its
 * days and the saying of whose it is; the readings, the rows that were not taken in, the right with its limits and what was changed
 * are the other parts. What can be done the server says.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ChangesOfAnAccount from '../../../components/enterprise/connect/ChangesOfAnAccount.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KeyOfAnAccount from '../../../components/enterprise/connect/KeyOfAnAccount.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PreviewResult from '../../../components/enterprise/builder/PreviewResult.vue';
import RefusedList from '../../../components/enterprise/connect/RefusedList.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RightAndLimits from '../../../components/enterprise/connect/RightAndLimits.vue';
import RunList from '../../../components/enterprise/connect/RunList.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import SourcesFound from '../../../components/enterprise/connect/SourcesFound.vue';
import StepsDone from '../../../components/enterprise/connect/StepsDone.vue';
import StorageOfAnAccount from '../../../components/enterprise/connect/StorageOfAnAccount.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WhatPasses from '../../../components/enterprise/connect/WhatPasses.vue';
import WordsNobodyKnows from '../../../components/enterprise/connect/WordsNobodyKnows.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten, calledBy, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { glide } from '../../../lib/motion.js';
import { onSignal } from '../../../lib/signal.js';
import { opensPart } from '../../../lib/pages.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useConnectedAccountActs } from '../../../composables/useConnectedAccountActs.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWhoseSource } from '../../../composables/useWhoseSource.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.account.${key}`, values);
const route = useRoute();
const router = useRouter();
const number = computed(() => Number(route.params.account));
/** What a source says that nobody described is told to whoever keeps the connection. */
const keepsIt = computed(() => opensPart(useAuthStore().pageOf('enterprise.account'), 'connect'));
const mayTurn = computed(() => opensPart(useAuthStore().pageOf('enterprise.settings'), 'turn'));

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
const partAt = (value) => ({ path: route.path, query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(value === 'reading' ? {} : { part: value }) } });

const store = useEnterpriseStore();
const openable = useOpenable();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const at = (moment) => (moment === null ? null : formatDateTime(moment, locale.value));
const given = computed(() => account.value.sources.filter(({ state }) => state === 'given'));
const others = computed(() => account.value.sources.filter(({ state }) => state !== 'given'));
/** Files are brought by somebody: there is nothing to choose of its sources, and nobody is asked for them. */
const isByHand = computed(() => account.value.origin === 'file');
/** Not read yet, so the way there is the whole of what can be done with it. */
const isBeginning = computed(() => ['draft', 'validated', 'authorised', 'tested'].includes(account.value.state));
const why = computed(() => (health.value.why ? say(health.value.why, locale.value) : account.value.state_why ? inLanguage(locale.value, account.value.state_why, account.value.state_why_ar) : null));
const provider = computed(() => ({ name: asWritten(named(account.value.provider)), to: `/enterprise/integrations/catalogue/${account.value.provider.key}` }));
/** Whom it is read for: the companies its sources were given to, or this one as long as none was. */
const readFor = computed(() => {
    const all = new Map(given.value.filter(({ company }) => company).map(({ company }) => [company.id, asWritten(named(company))]));
    return all.size > 0 ? inOneLine([...all.values()], locale.value) : asWritten(inLocale(store.company, 'name', locale.value));
});
const isForSeveral = computed(() => new Set(given.value.map(({ company }) => company?.id)).size > 1);
const facts = computed(() => {
    const its = health.value.evidence;
    // Of one that is being connected nothing is said to be missing. Whether what belongs to other companies was read, is not known here.
    const never = isBeginning.value ? null : word('never');

    return [
        ...(isBeginning.value ? [{ key: 'provider', label: word('provider'), value: provider.value.name, to: provider.value.to }] : []),
        { key: 'answered', label: word('answered'), value: at(its.answered_at) ?? never, sentence: true },
        { key: 'whole', label: word('whole'), value: at(its.whole_at) ?? (its.is_elsewhere ? null : never), sentence: true },
        { key: 'failing', label: word('failing'), value: at(its.failing_since), sentence: true },
        { key: 'resting', label: word('resting'), value: at(its.resting_until), sentence: true },
    ].filter(({ key, value }) => value !== null && !(isQuiet.value && ['answered', 'whole'].includes(key)));
});

/** Nothing waits: when it was last read whole leads the piece beside, and is said nowhere else. Since when it does not answer, and until when it rests, stay under where it stands. */
const isQuiet = computed(() => !isOver.value && !health.value.next && health.value.evidence.whole_at !== null);

/** What leads on where it stands, by the step the server names: an act, or the page or the part where it is done. */
const LEADS = { renew_the_right: ['renew', 'rotate'], widen_the_right: ['allow_rights', 'rotate', 'renew'], resume: ['resume'], set_budget: ['set_budget'], look_into_the_account: ['find_sources'] };
const PLACES = { look_at_the_run: 'runs', look_at_what_was_refused: 'refused', read_now: 'reading', read_the_days: 'reading', choose_what_is_read: 'reading' };
const next = computed(() => health.value?.next ?? null);
const lead = computed(() => (LEADS[next.value?.code] ?? []).map((one) => acts.value.find(({ key }) => key === one)).find(Boolean) ?? null);
const wayOn = computed(() => {
    const code = next.value?.code;
    const to = isByHand.value && code === 'choose_what_is_read' ? ['/enterprise/integrations/files', t('enterprise.center.catalogue.file')]
        : isBeginning.value ? [`/enterprise/integrations/accounts/${account.value.id}/connect`, word('goOn')]
        : code === 'let_go_on' ? ['/enterprise/settings/stops', word('toStops')]
        : code === 'turn_on' ? ['/enterprise/settings', t('enterprise.base.pages.settings')] : null;

    return to && openable(to[0]) ? { to: to[0], label: to[1] } : null;
});
const nextAt = computed(() => PLACES[next.value?.code] ?? null);
/** The part where it is done lies under this window: it is opened, and brought into sight. */
const under = ref(null);
async function goTo(one) {
    if (one !== part.value) await router.replace(partAt(one));
    await nextTick();
    under.value?.scrollIntoView?.({ block: 'start', behavior: glide() });
}
const isStorage = computed(() => next.value?.code === 'decide_storage' && (life.value.storages ?? []).some(({ state }) => state === 'asked'));
/** The page where it is done may be read by whoever cannot take the step there: for them the piece is not on lime. */
const isMine = computed(() => Boolean(lead.value || ((wayOn.value || nextAt.value) && (next.value.code === 'turn_on' ? mayTurn.value : keepsIt.value))));

const ON_ITS_PART = ['renew', 'rotate', 'take_back_secret', 'allow_rights', 'set_budget', 'move_version', 'back_version', 'take_diagnosis'];
const renew = computed(() => acts.value.find(({ key }) => ['rotate', 'renew'].includes(key)) ?? null);
const heading = computed(() => acts.value.filter(({ key }) => !ON_ITS_PART.includes(key) && key !== lead.value?.key && !(isBeginning.value && ['activate', 'test', 'find_sources'].includes(key))));
/** What stands by its name: the first two. What ends the account, or its reading, is never one of them. */
const ENDS = ['stop', 'disconnect', 'retire'];
const inSight = computed(() => heading.value.filter(({ key }) => !ENDS.includes(key)).slice(0, 2));
const more = computed(() => heading.value.filter((act) => !inSight.value.includes(act)));

const whose = useWhoseSource(() => told.load());
const noteOf = (source) => inOneLine([inLanguage(locale.value, source.kind_label, source.kind_label_ar), isForSeveral.value && source.company ? asWritten(named(source.company)) : null, source.currency, source.zone], locale.value);
const aside = computed(() => health.value.evidence.kept_aside);
const partLabel = (value) => (value === 'refused' && aside.value > 0 ? `${word('parts.refused')} ${formatNumber(aside.value, { locale: locale.value })}` : word(`parts.${value}`));
const parts = computed(() => PARTS.map((value) => ({ value, label: partLabel(value) })));
</script>

<template>
  <ResourceState :resource="told" :rows="8" page>
    <EnterprisePage :title="account.name">
      <template #actions>
        <span v-if="heading.length > 0" class="acts">
          <UiButton v-for="act in inSight" :key="act.key" size="sm" @click="act.run">{{ act.label }}</UiButton>
          <DropMenu v-if="more.length > 0" :label="calledBy(word('act.more'), account.name)">
            <template #opener>{{ word('act.more') }}<UiIcon name="down" :size="14" /></template>
            <button v-for="act in more" :key="act.key" type="button" @click="act.run">{{ act.label }}</button>
          </DropMenu>
        </span>
      </template>

      <Gripping form="step" stacked :wide="8" :rows="[190, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('now')" :wide="12" :grips="grips">
            <p class="state">{{ isBeginning && why ? isolateFigures(why) : say(health.state, locale) }}</p>
            <p v-if="why" class="why">{{ isBeginning ? say(health.state, locale) : isolateFigures(why) }}</p>
            <StepsDone v-if="isBeginning" class="drawn" :steps="life.steps" />
            <WhatPasses v-else class="drawn" :from="provider" :to="readFor" :its="health.evidence" />
            <template v-if="facts.length > 0" #foot><FactList class="facts" :facts="facts" /></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="isOver" hue="graphite" :title="word('leaveThere')" :wide="12" :grips="grips"><p class="says">{{ isolateFigures(say(life.at_the_provider, locale)) }}</p></Tile>
          <StorageOfAnAccount v-else-if="isStorage" :account="account.id" :life="life" only="waiting" :grips="grips" @decided="told.load()" />
          <Tile v-else-if="next" v-bind="onSignal(isMine)" :title="word('next')" :wide="12" :grips="grips">
            <p class="next">{{ isolateFigures(say(next, locale)) }}</p>
            <div v-if="lead || wayOn || nextAt" class="do">
              <UiButton v-if="lead" variant="primary" @click="lead.run">{{ lead.label }}</UiButton>
              <UiButton v-else-if="wayOn" variant="primary" :to="wayOn.to">{{ wayOn.label }}</UiButton>
              <UiButton v-else variant="primary" @click="goTo(nextAt)">{{ word(`parts.${nextAt}`) }}</UiButton>
            </div>
          </Tile>
          <Tile v-else-if="isQuiet" hue="teal" :title="word('whole')" :wide="12" :grips="grips">
            <p class="next">{{ isolateFigures(at(health.evidence.whole_at)) }}</p>
            <p class="says after">{{ word('answered') }}: {{ isolateFigures(at(health.evidence.answered_at) ?? word('never')) }}</p>
          </Tile>
          <KeyOfAnAccount v-else :secrets="account.secrets" :to="partAt('right')" :renew="renew" :grips="grips" />
        </template>
        <KeyOfAnAccount v-if="next || isOver || isStorage || isQuiet" :secrets="account.secrets" :to="partAt('right')" :renew="lead ? null : renew" />
      </Gripping>

      <Tile v-if="seen" :title="t('enterprise.center.steps.tryIt')" :wide="12"><PreviewResult :seen="{ ...seen.page, asked: 'account' }" /></Tile>
      <StorageOfAnAccount :account="account.id" :life="life" :only="isStorage ? 'others' : null" @decided="told.load()" />
      <WordsNobodyKnows v-if="part === 'reading' && keepsIt && !isBeginning" :account="account.id" :is-written="account.origin === 'written'" />

      <div ref="under" class="under"><Sheet :title="word(`parts.${part}`)" quiet>
        <div class="tabs"><SegmentedTabs :model-value="part" :options="parts" :aria-label="word('partsLabel')" @update:model-value="router.replace(partAt($event))" /></div>
        <SheetPart v-if="part === 'reading' && isByHand" :title="word('sources')" :note="word('byHand')"><SourcesFound :sources="account.sources" opens @changed="told.load()" /></SheetPart>
        <template v-else-if="part === 'reading'">
          <SheetPart v-for="source in given" :key="source.id" :title="source.name" :note="noteOf(source)">
            <template v-if="source.may.length > 0" #acts>
              <span class="acts">
                <UiButton v-if="source.may.includes('give')" size="sm" variant="ghost" :aria-label="calledBy(word('act.change'), source.name)" @click="whose.give(source)">{{ word('act.change') }}</UiButton>
                <UiButton v-if="source.may.includes('take_back')" size="sm" variant="ghost" :aria-label="calledBy(t('enterprise.center.steps.takeBack'), source.name)" @click="whose.takeBack(source)">{{ t('enterprise.center.steps.takeBack') }}</UiButton>
              </span>
            </template>
            <p v-if="source.held_back_at" class="held"><b>{{ word('heldBack') }}</b> {{ inLanguage(locale, source.held_back_why, source.held_back_why_ar) }}</p>
            <StreamList :source="source" :refused-at="partAt('refused')" @changed="told.load()" />
          </SheetPart>
          <SheetPart v-if="others.length > 0 || given.length === 0" :title="word(given.length > 0 ? 'besides' : 'sources')"><SourcesFound :sources="others" @changed="told.load()" /></SheetPart>
        </template>
        <SheetPart v-else-if="part === 'runs'"><RunList :of="{ account: account.id }" /></SheetPart>
        <SheetPart v-else-if="part === 'refused'"><RefusedList :of="{ account: account.id }" /></SheetPart>
        <SheetPart v-else-if="part === 'right'"><RightAndLimits :account="account" :life="life" :health="health" :connector="connector" :acts="acts" /></SheetPart>
        <SheetPart v-else><ChangesOfAnAccount :changes="account.changes" /></SheetPart>
      </Sheet></div>
      <LegalDialog :dialog="whose.dialog" />
      <LegalDialog :dialog="dialog" />
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.state { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.why { margin: var(--space-2) 0 0; font-size: var(--type-3); line-height: var(--leading-body); }
.drawn { margin-block: var(--space-5) var(--space-4); }
.next { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says, .held { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.after { margin-block-start: var(--space-2); }
.held { margin-block-end: var(--space-3); }
.do { margin-block-start: auto; padding-block-start: var(--space-4); }
.under { scroll-margin-block-start: 120px; }
.tabs { max-width: 100%; padding: var(--space-4) var(--table-inset) 0; overflow-x: auto; }
@media (max-width: 760px) { .state { font-size: var(--type-5); line-height: var(--leading-head); } }
</style>
