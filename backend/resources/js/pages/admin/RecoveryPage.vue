<script setup>
/*
 * One recovery: where it stands, what the reader may do about it now, how the person was checked, and
 * every step of it.
 *
 * What somebody agrees to is what is on this page. The digest of it goes back with the answer, and the
 * server refuses where it has changed since.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskedOfYou from '../../components/recovery/AskedOfYou.vue';
import FactList from '../../components/legal/FactList.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import PageSection from '../../components/PageSection.vue';
import RecoveryLink from '../../components/recovery/RecoveryLink.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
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

const facts = computed(() => {
    const one = recovery.value;

    return [
        { key: 'who', label: t('recovery.one.signsInAs'), value: one.account.signs_in_as },
        { key: 'password', label: t('recovery.one.password'), value: said(one.password_mode), sentence: true },
        { key: 'opened_by', label: t('recovery.openedBy'), value: one.opened_by },
        { key: 'opened_at', label: t('recovery.openedAt'), value: at(one.opened_at) },
        { key: 'told', label: t('recovery.one.told'), value: formatFacts([said(one.person_told), at(one.person_told?.at)], locale.value), sentence: true },
        { key: 'until', label: t(one.state.code === 'waiting' ? 'recovery.one.agreeBy' : 'recovery.one.standsUntil'), value: one.is_open ? at(one.stands_until) : null },
        { key: 'ended_at', label: t('recovery.ended'), value: at(one.ended_at) },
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
    <router-link to="/admin/recoveries" class="back">{{ t('recovery.one.back') }}</router-link>
    <PageHeader :title="recovery ? t('recovery.one.title', { name }) : t('recovery.title')">
      <template #actions>
        <UiButton v-if="recovery?.is_open" variant="ghost" :loading="resource.isLoading.value" @click="resource.load()">{{ t('app.refresh') }}</UiButton>
      </template>
    </PageHeader>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('recovery.one.notHere')" :body="t('recovery.one.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <section class="now">
        <StatusChip :tone="toneOf(recovery.state)" :label="said(recovery.state)" />
        <p v-for="line in next.filter(Boolean)" :key="line">{{ isolateFigures(line) }}</p>
        <AskedOfYou v-if="recovery.person_told?.ask" :title="t('recovery.one.tellThem')" :lines="[said(recovery.person_told.ask)]" />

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
        <p v-if="recovery.may.make_link && recovery.link.made > 0" class="now__quiet">{{ isolateFigures(t('recovery.one.made', { n: recovery.link.made, most: recovery.link.at_most })) }}</p>
        <RefusalNote v-if="ending === null" :reasons="refusals" />
      </section>

      <div class="two">
        <PageSection :title="t('recovery.one.checked')">
          <div class="box"><FactList :facts="check" /></div>
        </PageSection>
        <PageSection :title="t('recovery.one.about')">
          <div class="box"><FactList :facts="facts" /></div>
        </PageSection>
      </div>

      <PageSection :title="t('recovery.one.steps')">
        <RowList :rows="steps" />
      </PageSection>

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
.back { justify-self: start; align-self: flex-start; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.back:hover { text-decoration: underline; }
.now {
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.now p { margin: 0; max-width: 52rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.now p + p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.now .now__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.now__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.two { display: grid; gap: var(--space-4); }
.box { padding: var(--space-2) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
@media (min-width: 960px) {
    .two { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
}
</style>
