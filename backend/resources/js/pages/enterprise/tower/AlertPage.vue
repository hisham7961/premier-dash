<script setup>
/* One matter with everybody who saw it: what each of them says and from when, why it stands where it does, and what may be done with it. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import DayLine from '../../../components/DayLine.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitingOpening from '../../../components/enterprise/opening/WaitingOpening.vue';
import { formatDate, formatDateTime, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { daysBetween, howFar } from '../../../lib/legalDuty.js';
import { SEVERITY_TONES, today } from '../../../lib/legalRisk.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const word = (key, values) => t(`enterprise.tower.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const { alert } = useRoute().params;
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/tower/alerts/${alert}`));
const one = computed(() => read.data.value?.data ?? null);
/** What comes is waited for in its own shape. */
const isWaiting = computed(() => read.data.value === null && ['idle', 'loading'].includes(read.state.value));
/** Closed here and gone from the list: there is nothing left to read again. */
const isGone = ref(false);
const dialog = useDialog(({ data } = {}) => (data === null ? (isGone.value = true) : read.load()));
const all = computed(() => `/enterprise?view=tower.alerts&entity=${scope.value.id}`);

/** Where it is kept, for a reader who may go there. */
const kept = computed(() => opens(one.value.link ?? one.value.may.closed_where));

const facts = computed(() => [
    ['since', word('since'), day(one.value.since)], ['due', word('due'), day(one.value.due)],
    ['areas', word('areas'), formatList(one.value.areas.map(say), locale.value)], ['sure', word('sure'), say(one.value.sure)],
]);
/** How long it has been open, where nothing says what it is worth; and its two days as they stand to today. */
const open = computed(() => (one.value.since ? { state: 'ok', value: Math.max(0, daysBetween(one.value.since, today())), meta: { unit: 'days' } } : null));
const days = computed(() => ['since', 'due'].filter((key) => one.value[key]).map((key) => ({ key, name: word(key), days: daysBetween(today(), one.value[key]) })));
/** Beside today a day that is still to come says something; the day it began alone says what the figure says. */
const hasLine = computed(() => days.value.length > 1);
const isHead = (said) => said !== null && [say(one.value.title), say(one.value.says)].includes(said);
const told = computed(() => one.value.told.map((its) => ({
    key: its.key, name: say(its.from), to: its.link, state: say(its.severity_said), tone: SEVERITY_TONES[its.severity] ?? 'neutral',
    about: [say(its.title), say(its.says)].filter((said) => one.value.told.length > 1 || !isHead(said)).concat([its.until ? `${word('putOffUntil')} ${day(its.until)}` : null, its.as_of ? word('read', { when: formatDateTime(its.as_of, locale.value) }) : null]).filter(Boolean),
})));

const why = { key: 'why', type: 'long', label: word('why'), required: true, wide: true };
const putOff = () => dialog.ask({
    title: word('putOff'), action: word('putOff'), body: word(one.value.severity === 'critical' ? 'putOffStays' : 'putOffMeans'), said: word('done.putOff'),
    fields: [{ key: 'until', type: 'date', label: word('until'), hint: word('untilHint', { day: day(one.value.last_day) }), required: true }, why], send: (body) => api.post(`/tower/alerts/${alert}/put-off`, body),
});
const close = () => dialog.ask({
    title: word('close'), action: word('close'), body: word('closeMeans'), said: word('done.close'),
    fields: [{ key: 'verdict', type: 'choice', label: word('verdict'), required: true, options: one.value.verdicts.map(({ key, said }) => ({ value: key, label: say(said) })) }, why], send: (body) => api.post(`/tower/alerts/${alert}/close`, body),
});
const busy = ref(false);
async function press(act) {
    busy.value = true;

    try {
        await api.post(`/tower/alerts/${alert}/${act}`);
        useUiStore().toast(word(`done.${act}`), 'success');
        await read.load();
    } catch (error) {
        useUiStore().toast(error.message, 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <EnterprisePage v-if="isGone" :title="word('pages.alert')">
    <StateBlock state="empty" :title="word('gone')"><OpenableLink class="way" :to="all">{{ word('toAll') }}</OpenableLink></StateBlock>
  </EnterprisePage>
  <EnterprisePage v-else-if="isWaiting" :title="word('pages.alert')"><WaitingOpening pair /></EnterprisePage>
  <ResourceState v-else-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="say(one.title)" :subtitle="say(one.says)" :whose="inLocale(one.company, 'name', locale)">
    <Gripping form="step" :wide="7" :rows="hasLine ? [200, 200] : [150, 110]" class="matter">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word(one.worth ? 'worth' : 'since')" :to="one.link" :wide="12" :grips="grips" class="matter">
          <p class="matter__figure big"><BigFigure :metric="one.worth ?? open" /></p>
          <p class="matter__stands"><StatusChip :label="say(one.severity_said)" :tone="SEVERITY_TONES[one.severity] ?? 'neutral'" /><span>{{ say(one.state_said) }}</span></p>
          <DayLine v-if="hasLine" class="matter__days" :items="days" :label="[word('since'), word('due')].join(t('enterprise.ground.apart'))" :today="t('legal.when.today')" :write="(many) => howFar(many, { t, tn })" :height="150" />
          <FactsOf class="matter__facts" :facts="facts" />
        </Tile>
      </template>
      <!-- Who follows it, and what may be done with it: the act stands where it is seen what it changes. -->
      <template #beside="{ grips }">
        <Tile rank="signal" :title="word('who')" :wide="12" :grips="grips" class="hand">
          <p class="hand__who" dir="auto">{{ one.who ?? word('nobody') }}</p>
          <p v-if="one.may.closed_where" class="hand__note">{{ word('endsElsewhere') }}</p>
          <div v-if="kept || one.may.take || one.may.put_off || one.may.wake || one.may.close" class="hand__acts">
            <UiButton v-if="one.may.take" variant="primary" :loading="busy" @click="press('take')">{{ word('take') }}</UiButton>
            <!-- Where it cannot be taken here, the way to where it is kept is the act. -->
            <UiButton v-if="kept" :variant="one.may.take ? 'secondary' : 'primary'" :to="kept">{{ word('openThere') }}</UiButton>
            <UiButton v-if="one.may.wake" variant="secondary" :loading="busy" @click="press('wake')">{{ word('wake') }}</UiButton>
            <UiButton v-if="one.may.put_off" variant="secondary" @click="putOff">{{ word('putOff') }}</UiButton>
            <UiButton v-if="one.may.close" variant="secondary" @click="close">{{ word('close') }}</UiButton>
          </div>
        </Tile>
      </template>
    </Gripping>
    <TileGrid>
      <Tile :title="word('seenBy')" :wide="7"><p v-if="told.length > 1" class="quiet">{{ word('seenBySays') }}</p><RowList :rows="told" bare /></Tile>
      <Tile :title="word('whyHere')" :wide="5" class="reasons">
        <p v-if="one.rank.first" class="quiet">{{ word('alwaysFirst') }}</p>
        <SaidLines :said="one.rank.why" />
        <ScoreCard :title="word('version', { version: one.rank.version })" :score="one.rank.score" :name-of="(key) => say(one.rank.names[key]) ?? key" />
      </Tile>
    </TileGrid>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* Two pieces and no third: the one beside stands as tall as the one it grips into. */
.matter.is-gripping :deep(> .gripping__beside) { grid-row: 1 / 3; }
.matter__figure { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.matter__stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: var(--space-3) 0 0; color: var(--text-2); font-size: var(--type-1); }
.matter__days { margin-block: auto var(--space-4); padding-block-start: var(--space-4); }
.matter__facts { margin-block-start: auto; padding-block-start: var(--space-4); }
.way { display: inline-flex; align-self: flex-start; align-items: center; min-height: 40px; color: inherit; font-size: var(--type-1); font-weight: var(--weight-name); }
.hand__who { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.hand__note { max-inline-size: 44ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.hand__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-5); }
.reasons :deep(.tile__body) { display: grid; align-content: start; gap: var(--space-3); }
.quiet { margin: 0 0 var(--space-3); color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
