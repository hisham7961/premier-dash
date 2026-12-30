<script setup>
/*
 * One recovery: whose it is and where it stands on its hours, beside it the next step with its act, and then what somebody has to read
 * before they do it: how the person was checked, who asked, and every step of it. The step stands on lime where this reader takes it.
 *
 * What somebody agrees to is what is on this page. The digest of it goes back with the answer, and the
 * server refuses where it has changed since.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ActDialog from '../../components/legal/ActDialog.vue';
import FactList from '../../components/legal/FactList.vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import UiIcon from '../../components/UiIcon.vue';
import WayBack from '../../components/recovery/WayBack.vue';
import { onSignal } from '../../lib/signal.js';
import RecoveryLink from '../../components/recovery/RecoveryLink.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { recoveries as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../lib/format.js';
import { toneOf, word } from '../../lib/recoveries.js';
import { useAct } from '../../composables/useAct.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';
import { useStrongAct } from '../../composables/useStrongAct.js';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const ui = useUiStore();
const { t, locale } = useI18n();
const strongly = useStrongAct();

/** Kept while the page is being left: the address changes before the page is gone. */
const id = computed((before) => route.params.recovery ?? before);
const resource = useResource((signal) => api.one(id.value, signal));
const recovery = computed(() => resource.data.value?.data ?? null);

watch(id, () => { resource.clear(); resource.load(); }, { immediate: true });

const name = computed(() => asWritten(recovery.value?.account.name));
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);
const said = (one) => word(one, locale.value);

/* ── Where it stands ────────────────────────────────────────────────────────────────────── */

const next = computed(() => {
    const { state, may, link, no_link_because: held, no_longer_good_because: gone, no_agreement_because: notTheirs, usable_from: from } = recovery.value;
    const say = (key, more = {}) => t(`recovery.one.next.${key}`, { name: name.value, ...more });
    const until = at(link.expires_at);

    // The link somebody has opens nothing any more, so nothing is said of when it works.
    if (gone) return [said(gone)];

    switch (state.code) {
        case 'waiting': return [say('waiting'), may.agree ? say('answer') : null, notTheirs ? said(notTheirs) : null];
        case 'ready': return [may.make_link ? say(link.made > 0 ? 'again' : 'make') : said(held)];
        case 'issued': return [new Date(from) > new Date() ? say('later', { from: at(from), until }) : say('now', { until })];
        case 'begun': return [say('begun')];
        case 'finished': return [say('finished')];
        case 'contested': return [say('contested'), say('asBefore')];
        default: return [say('asBefore')];
    }
});

/** A step this reader can take now, and not only end the matter. */
const isMine = computed(() => Boolean(recovery.value?.may.make_link || recovery.value?.may.agree));

/** Who, and why; the hours stand on the drawing. */
const facts = computed(() => {
    const one = recovery.value;

    return [
        { key: 'password', label: t('recovery.one.password'), value: said(one.password_mode), sentence: true },
        { key: 'opened_by', label: t('recovery.openedBy'), value: one.opened_by },
        { key: 'told', label: t('recovery.one.told'), value: formatFacts([said(one.person_told), at(one.person_told?.at)], locale.value), sentence: true },
        { key: 'ended_by', label: t('recovery.one.endedBy'), value: one.ended_by },
        { key: 'because', label: t('recovery.one.because'), value: one.second_person_because.map(said).join(' ') || null, sentence: true },
    ];
});

const check = computed(() => {
    const { identity, reason } = recovery.value;

    return [
        { key: 'method', label: t('recovery.one.method'), value: said(identity.method), sentence: true },
        { key: 'channel', label: t('recovery.one.channel'), value: said(identity.channel), sentence: true },
        { key: 'checked', label: t('recovery.one.what'), value: identity.checked },
        { key: 'reason', label: t('recovery.one.reason'), value: reason },
    ];
});

const steps = computed(() => recovery.value.steps.map((one, index) => ({
    key: index,
    name: said(one.step),
    about: [formatFacts([one.by, at(one.at)], locale.value), ...one.because.map(said)],
})));

/* ── What the reader does about it ──────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
/** Which of the buttons was pressed, so that only that one shows it is working. */
const doing = ref(null);
const made = ref(null);

/** Only the server says how a thing stands after an act, so its answer is what the page shows next, without a link that was in it. */
async function act(which, request, done = () => {}) {
    doing.value = which;
    let answer = null;
    if (!await run(async () => { answer = await request(); })) return false;
    resource.data.value = { data: answer.data };
    done(answer);

    return true;
}

const makeLink = () => act('link', () => strongly(() => api.link(id.value)), (answer) => { made.value = answer; });

const agree = () => act(
    'agree',
    () => strongly(() => api.approve(id.value, { seen_digest: recovery.value.digest })),
    ({ data }) => ui.toast(t('recovery.one.agreed', { name: asWritten(data.opened_by) }), 'success'),
);

/** The two that end it, each asked about once more. */
const ENDS = {
    decline: { title: 'recovery.one.declineTitle', action: 'recovery.one.decline', done: 'recovery.one.declined', send: () => api.refuse(id.value, { seen_digest: recovery.value.digest }) },
    withdraw: { title: 'recovery.one.withdrawTitle', action: 'recovery.one.withdraw', done: 'recovery.one.withdrawn', send: () => api.withdraw(id.value) },
};
const ending = ref(null);

function askToEnd(how) {
    forget();
    ending.value = how;
}

async function end() {
    const how = ENDS[ending.value];
    if (await act(ending.value, how.send, () => ui.toast(t(how.done), 'success'))) ending.value = null;
}
</script>

<template>
  <PageBody>
    <PageHeader :title="recovery ? t('recovery.one.title', { name }) : t('recovery.title')">
      <template #way><router-link class="way" to="/admin/recoveries"><UiIcon name="chevron" class="way__mark" :size="16" />{{ t('recovery.one.back') }}</router-link></template>
      <template v-if="recovery?.is_open" #actions><UiButton size="sm" variant="ghost" :loading="resource.isLoading.value" @click="resource.load()">{{ t('app.refresh') }}</UiButton></template>
    </PageHeader>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('recovery.one.notHere')" :body="t('recovery.one.notHereBody')" :retryable="false">
      <router-link to="/admin/recoveries">{{ t('recovery.one.back') }}</router-link>
    </StateBlock>
    <ResourceState v-else :resource="resource">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :rows="[230, 130]" @retry="again" /></template>
      <Gripping form="step" :rows="[recovery.person_told?.ask ? 230 : 320, 130]" stacked>
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('recovery.title')" :wide="12" :grips="grips">
            <div class="whose">
              <div>
                <p class="whose__name"><bdi>{{ recovery.account.name }}</bdi></p>
                <p class="whose__as"><bdi>{{ recovery.account.signs_in_as }}</bdi></p>
              </div>
              <StatusChip :tone="toneOf(recovery.state)" :label="said(recovery.state)" />
              <WayBack class="whose__way" :recovery="recovery" :gone="Boolean(recovery.no_longer_good_because)" />
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(isMine)" :title="t('recovery.one.nextStep')" :wide="12" :grips="grips">
            <div class="now__next"><p v-for="line in next.filter(Boolean)" :key="line">{{ isolateFigures(line) }}</p></div>
            <div v-if="recovery.may.make_link || recovery.may.answer || recovery.may.withdraw" class="now__acts">
              <UiButton v-if="recovery.may.make_link" :variant="recovery.state.code === 'issued' ? 'secondary' : 'primary'" :loading="busy && doing === 'link'" @click="makeLink">
                {{ t(recovery.link.made > 0 ? 'recovery.one.makeAnother' : 'recovery.one.make') }}
              </UiButton>
              <template v-if="recovery.may.answer">
                <UiButton v-if="recovery.may.agree" variant="primary" :loading="busy && doing === 'agree'" @click="agree">{{ t('recovery.one.agree') }}</UiButton>
                <UiButton @click="askToEnd('decline')">{{ t('recovery.one.decline') }}</UiButton>
              </template>
              <UiButton v-if="recovery.may.withdraw" variant="ghost" @click="askToEnd('withdraw')">{{ t('recovery.one.withdraw') }}</UiButton>
            </div>
            <p v-if="recovery.may.make_link" class="now__quiet">
              {{ recovery.link.made > 0 ? isolateFigures(t('recovery.one.made', { n: recovery.link.made, most: recovery.link.at_most })) : t('recovery.one.makeBody') }}
            </p>
            <RefusalNote v-if="ending === null" :reasons="refusals" />
          </Tile>
        </template>
        <Tile v-if="recovery.person_told?.ask" hue="amber" :title="t('recovery.one.tellThem')" :wide="12"><p class="tell">{{ isolateFigures(said(recovery.person_told.ask)) }}</p></Tile>
      </Gripping>

      <Sheet>
        <SheetPart beside :title="t('recovery.one.checked')"><FactList :facts="check" /></SheetPart>
        <SheetPart beside :title="t('recovery.one.about')"><FactList :facts="facts" /></SheetPart>
        <SheetPart beside :title="t('recovery.one.steps')"><RowList bare :rows="steps" /></SheetPart>
      </Sheet>

      <ActDialog
        :open="ending !== null"
        size="sm"
        danger
        :title="ending ? t(ENDS[ending].title) : ''"
        :body="t('recovery.one.ends', { name })"
        :action="ending ? t(ENDS[ending].action) : ''"
        :busy="busy"
        :refusals="refusals"
        @done="end"
        @close="ending = null"
      />
    </ResourceState>

    <RecoveryLink :made="made" @close="made = null" />
  </PageBody>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: 36px; color: var(--text-2); font-size: var(--type-1); text-decoration: none; }
.way:hover { color: var(--text); }
html:not([dir='rtl']) .way__mark { transform: scaleX(-1); }
.whose { display: grid; gap: var(--space-4); justify-items: start; align-content: space-between; flex: 1; }
.whose p { margin: 0; overflow-wrap: anywhere; }
.whose__name { max-inline-size: calc(100% - var(--reach, 0px)); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.whose__as { color: var(--text-2); }
.whose__way { inline-size: 100%; margin-block-start: var(--space-5); }
.now__next { display: grid; gap: var(--space-2); }
.now__next p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); }
.now__next p:first-child { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.now__quiet { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.now__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.tell { margin: 0; line-height: var(--leading-body); }
</style>
