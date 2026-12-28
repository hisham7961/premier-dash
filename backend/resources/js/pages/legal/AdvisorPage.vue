<script setup>
/*
 * One adviser: whether they have opened their account, what they are or were engaged for, the
 * licences somebody here was shown, and who says that the account is their own. No professional
 * register is connected, so a licence is what we were shown and never more than that.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkOnce from '../../components/legal/LinkOnce.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RowList from '../../components/legal/RowList.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { ENGAGEMENT_TONES, LICENCE_TONES } from '../../lib/advice.js';
import { formatDate, formatDateRange, formatDateTime } from '../../lib/format.js';
import { inOneLine } from '../../lib/legalDuty.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalAdvisers as api } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const offered = useChoices();

const id = useRecordId('advisor');
const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const adviser = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? null);
const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);
const when = (value) => formatDateTime(value, locale.value);

/* ── The invitation ────────────────────────────────────────────────────────────────────── */

const invitation = computed(() => adviser.value.invitation);
const isWaited = computed(() => invitation.value !== null && invitation.value.state !== 'accepted');
const link = ref(null);
const act = useAct();

async function again() {
    if (!await act.run(async () => { link.value = await api.inviteAgain(id.value); })) return;
    record.load();
}

const dialog = useDialog(() => record.load());
const takeBack = () => ({
    title: t('legal.adviser.invite.takeBack'),
    body: t('legal.adviser.invite.takeBackBody', { name: asWritten(adviser.value.name) }),
    action: t('legal.adviser.invite.takeBack'),
    danger: true,
    size: 'sm',
    said: t('legal.adviser.invite.takenBack'),
    send: () => api.withdrawInvitation(id.value),
});

const facts = computed(() => [
    { key: 'signs', label: t('legal.adviser.signsInAs'), value: adviser.value.signs_in_as },
    { key: 'role', label: t('legal.adviser.role'), value: name(adviser.value.role) },
    // An account nobody has opened is what the notice above is about.
    { key: 'account', label: t('legal.adviser.standing'), value: adviser.value.active ? (isWaited.value ? null : t('legal.adviser.inUse')) : t('legal.adviser.blocked'), sentence: true },
    { key: 'invited', label: t('legal.adviser.invitedBy'), value: invitation.value && t('legal.adviser.byOn', { who: asWritten(invitation.value.invited_by), at: when(invitation.value.invited_at) }), sentence: true },
    { key: 'accepted', label: t('legal.adviser.openedOn'), value: invitation.value?.accepted_at && when(invitation.value.accepted_at) },
]);

/* ── What they are engaged for ─────────────────────────────────────────────────────────── */

const columns = computed(() => [
    { key: 'entity', label: t('legal.adviser.entity'), primary: true, prose: true },
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), prose: true },
    { key: 'state', label: t('legal.adviser.standing') },
]);
const open = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });
const engage = () => router.push({ name: 'legal.engagements', query: { adviser: id.value } });

/* ── What we were shown ────────────────────────────────────────────────────────────────── */

const licences = computed(() => adviser.value.standings.map((one) => ({
    key: one.id,
    of: one,
    name: inLocale(one, 'body', locale.value),
    about: [
        inOneLine([name(one.discipline_label), t('legal.adviser.licence.number', { number: asWritten(one.number) }), name(one.place)], locale.value),
        one.valid_until ? formatDateRange(one.valid_from, one.valid_until, locale.value) : t('legal.adviser.licence.noEnd', { date: day(one.valid_from) }),
        t('legal.adviser.licence.shown', { who: asWritten(one.attested_by), date: day(one.attested_at), what: asWritten(one.attested_on) }),
        one.withdrawn_because && t('legal.adviser.licence.offBecause', { why: asWritten(one.withdrawn_because) }),
    ],
    state: name(one.state_label),
    tone: LICENCE_TONES[one.state],
})));

const recordLicence = async () => ({
    title: t('legal.adviser.licence.record'),
    body: inLocale(meta.value.standing_note, 'text', locale.value),
    action: t('legal.adviser.licence.save'),
    fields: [
        { key: 'discipline', type: 'choice', label: t('legal.adviser.engage.field'), options: meta.value.choices.disciplines.map((row) => ({ value: row.key, label: name(row) })), required: true },
        await offered.place({ label: t('legal.adviser.licence.place'), required: true }),
        { key: 'body', type: 'both', label: t('legal.adviser.licence.body'), required: 'english' },
        { key: 'number', type: 'text', label: t('legal.adviser.licence.numberLabel'), required: true },
        { key: 'valid_from', type: 'date', label: t('legal.adviser.licence.from'), required: true },
        { key: 'valid_until', type: 'date', label: t('legal.adviser.licence.until'), hint: t('legal.adviser.licence.untilHint') },
        { key: 'attested_on', type: 'text', label: t('legal.adviser.licence.what'), hint: t('legal.adviser.licence.whatHint'), required: true, wide: true },
    ],
    send: (body) => api.recordStanding(id.value, body),
});

const takeOff = (one) => ({
    title: t('legal.adviser.licence.takeOff'),
    body: t('legal.adviser.licence.takeOffBody', { body: asWritten(inLocale(one, 'body', locale.value)) }),
    action: t('legal.adviser.licence.takeOff'),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.withdrawStanding(id.value, one.id, body),
});

/* ── Whose account it is ───────────────────────────────────────────────────────────────── */

/** Who confirmed it, or else what ended the last confirmation there was. */
const confirmed = computed(() => {
    const { given, ended } = adviser.value.vouching;
    if (ended === null) return given.map((one) => ({ key: one.id, name: t('legal.adviser.vouch.by', { who: asWritten(one.by) }), about: [when(one.at)], quote: one.how }));

    return [{ key: 'ended', name: inLocale(ended, 'text', locale.value), about: [ended.by ? t('legal.adviser.byOn', { who: asWritten(ended.by), at: when(ended.at) }) : when(ended.at)], quote: ended.why }];
});
const isConfirmed = computed(() => adviser.value.vouching.given.length > 0);
/** What to ask the adviser about besides, and why it is somebody else who confirms it. That a reader did stands in the list. */
const besides = computed(() => [...adviser.value.vouching.linked, ...meta.value.cannot_vouch.filter(({ key }) => key !== 'you_vouch_already')].map((one) => inLocale(one, 'text', locale.value)));

const vouch = () => ({
    title: t('legal.adviser.vouch.act'),
    body: [t('legal.adviser.vouch.body'), ...adviser.value.vouching.linked.map((one) => inLocale(one, 'text', locale.value))].join(' '),
    action: t('legal.adviser.vouch.act'),
    said: t('legal.adviser.vouch.said'),
    fields: [{ key: 'how', type: 'long', label: t('legal.adviser.vouch.how'), hint: t('legal.adviser.vouch.howHint'), required: true }],
    send: (body) => api.vouch(id.value, body),
});

const takeWordBack = () => ({
    title: t('legal.adviser.vouch.takeBack'),
    body: t('legal.adviser.vouch.takeBackBody', { name: asWritten(adviser.value.name) }),
    action: t('legal.adviser.vouch.takeBack'),
    danger: true,
    said: t('legal.adviser.vouch.takenBack'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.takeVouchingBack(id.value, body),
});

const renewed = computed(() => (link.value ? inLocale(link.value.meta.note, 'text', locale.value) : null));
</script>

<template>
  <LegalPage :title="adviser?.name ?? t('legal.adviser.title')" :subtitle="adviser?.role ? name(adviser.role) : null">
    <template v-if="adviser?.active" #actions>
      <UiButton variant="primary" @click="engage">{{ t('legal.adviser.engage.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.adviser.notFound')" :body="t('legal.adviser.notFoundBody')">
      <AlertBanner v-if="isWaited" tone="info" :title="name(invitation.state_label)" :body="isolateFigures(t(`legal.adviser.invite.${invitation.state}`, { at: when(invitation.expires_at) }))">
        <template #actions>
          <UiButton size="sm" variant="secondary" :loading="act.busy.value" @click="again">{{ t('legal.adviser.invite.again') }}</UiButton>
          <UiButton v-if="invitation.state === 'open'" size="sm" variant="ghost" @click="dialog.ask(takeBack)">{{ t('legal.adviser.invite.takeBack') }}</UiButton>
        </template>
      </AlertBanner>
      <RefusalNote :reasons="act.refusals.value" />

      <div class="columns">
        <div class="column">
          <PageSection :title="t('legal.adviser.tabs.engagements')" :framed="adviser.engagements.length > 0">
            <NothingYet v-if="adviser.engagements.length === 0" :text="t('legal.adviser.neverEngaged')" />
            <DataTable v-else :columns="columns" :rows="adviser.engagements" :row-to="open">
              <template #cell-entity="{ row }">
                <router-link :to="open(row)" class="name" @click.stop><bdi>{{ name(row.entity) }}</bdi></router-link>
                <span class="under">{{ name(row.discipline_label) }}</span>
              </template>
              <template #cell-purpose="{ row }">
                <span class="cell">
                  <bdi>{{ row.purpose }}</bdi>
                  <span class="under">{{ isolateFigures(formatDateRange(row.from, row.until, locale)) }}</span>
                </span>
              </template>
              <template #cell-state="{ row }"><StatusChip :tone="ENGAGEMENT_TONES[row.state]" :label="name(row.state_label)" /></template>
            </DataTable>
          </PageSection>

          <PageSection :title="t('legal.adviser.licence.title')" :subtitle="inLocale(meta.standing_note, 'text', locale)">
            <template #actions>
              <UiButton size="sm" variant="secondary" :loading="dialog.opening.value === 'licence'" @click="dialog.ask(recordLicence, 'licence')">{{ t('legal.adviser.licence.record') }}</UiButton>
            </template>
            <NothingYet v-if="licences.length === 0" :text="t('legal.adviser.licence.none')" />
            <RowList v-else :rows="licences">
              <template #acts="{ row }">
                <UiButton v-if="row.of.state !== 'withdrawn'" size="sm" variant="ghost" @click="dialog.ask(() => takeOff(row.of))">{{ t('legal.adviser.licence.takeOff') }}</UiButton>
              </template>
            </RowList>
          </PageSection>

          <PageSection v-if="!isWaited" :title="t('legal.adviser.vouch.title')" :subtitle="inLocale(meta.vouching_note, 'text', locale)">
            <template #actions>
              <UiButton v-if="isConfirmed" size="sm" variant="ghost" @click="dialog.ask(takeWordBack)">{{ t('legal.adviser.vouch.takeBack') }}</UiButton>
              <UiButton v-if="meta.cannot_vouch.length === 0" size="sm" variant="secondary" @click="dialog.ask(vouch)">{{ t('legal.adviser.vouch.act') }}</UiButton>
            </template>
            <NothingYet v-if="confirmed.length === 0" :text="t('legal.adviser.vouch.none')" />
            <RowList v-else :rows="confirmed" />
            <p v-for="line in besides" :key="line" class="beside">{{ line }}</p>
          </PageSection>
        </div>

        <PageSection :title="t('legal.adviser.account')">
          <FactList :facts="facts" />
        </PageSection>
      </div>
    </RecordState>

    <LegalDialog :dialog="dialog" />
    <LinkOnce
      :link="link?.data.link ?? null"
      :title="t('legal.adviser.invite.link', { name: asWritten(link?.data.name) })"
      :body="link ? t('legal.adviser.invite.linkBody', { at: when(link.data.invitation?.expires_at) }) : null"
      :note="renewed"
      @close="link = null"
    />
  </LegalPage>
</template>

<style scoped>
.columns { display: grid; gap: var(--space-5); }
.column { display: grid; align-content: start; gap: var(--space-5); min-width: 0; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.cell { display: inline-block; }
.beside { max-width: 46rem; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 1100px) {
    .columns { grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr); gap: var(--space-6); }
}
</style>
