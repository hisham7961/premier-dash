<script setup>
/*
 * One adviser: whether they have opened their account, what they are or were engaged for, the
 * licences somebody here was shown, and who says that the account is their own. No professional
 * register is connected, so a licence is what we were shown and never more than that.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import HoldsAlong from '../../components/legal/advisors/HoldsAlong.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkOnce from '../../components/legal/LinkOnce.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import Stations from '../../components/marks/Stations.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import WhoseAccount from '../../components/legal/advisors/WhoseAccount.vue';
import { asWritten, calledBy, inLocale } from '../../lib/bilingual.js';
import { dayOn, formatDate, formatDateRange, formatDateTime, formatList } from '../../lib/format.js';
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
    about: adviser.value.name,
    note: t('legal.adviser.invite.open', { at: when(invitation.value.expires_at) }),
    body: t('legal.adviser.invite.takeBackBody', { name: asWritten(adviser.value.name) }),
    action: t('legal.adviser.invite.takeBack'),
    danger: true,
    size: 'sm',
    said: t('legal.adviser.invite.takenBack'),
    send: () => api.withdrawInvitation(id.value),
});

/* ── What they are engaged for ─────────────────────────────────────────────────────────── */

const open = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });
const engage = () => router.push({ name: 'legal.engagements', query: { adviser: id.value } });

/* ── What we were shown ────────────────────────────────────────────────────────────────── */

/** The engagements and the licences on one measure: whether a licence reaches to the end of what it is needed for is seen there. */
const along = computed(() => [
    ...adviser.value.engagements.map((one) => ({
        key: `engagement-${one.id}`,
        group: t('legal.adviser.tabs.engagements'),
        name: name(one.entity),
        to: open(one),
        under: name(one.discipline_label),
        note: one.purpose && asWritten(one.purpose),
        from: one.from,
        until: (one.ended_at ? dayOn(one.ended_at) : null) ?? one.until,
        days: one.ended_at ? formatDateRange(one.from, one.until, locale.value) : null,
        looks: ['standing', 'not_begun'].includes(one.state) ? one.state : 'over',
        says: one.state === 'standing' ? null : name(one.state_label),
    })),
    ...adviser.value.standings.map((one) => ({
        key: `licence-${one.id}`,
        of: one,
        hue: 'teal',
        group: t('legal.adviser.licence.title'),
        name: inLocale(one, 'body', locale.value),
        under: inOneLine([name(one.discipline_label), t('legal.adviser.licence.number', { number: asWritten(one.number) }), name(one.place)], locale.value),
        note: [t('legal.adviser.licence.shown', { who: asWritten(one.attested_by), date: day(one.attested_at), what: asWritten(one.attested_on) }), one.withdrawn_because && t('legal.adviser.licence.offBecause', { why: asWritten(one.withdrawn_because) })].filter(Boolean).join('. '),
        from: one.valid_from,
        until: one.valid_until,
        days: one.valid_until ? null : t('legal.adviser.licence.noEnd', { date: day(one.valid_from) }),
        looks: { current: 'standing', not_begun: 'not_begun' }[one.state] ?? 'over',
        says: one.state === 'current' ? null : name(one.state_label),
    })),
]);

const recordLicence = async () => ({
    title: t('legal.adviser.licence.record'),
    about: adviser.value.name,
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
    about: inLocale(one, 'body', locale.value),
    note: inOneLine([name(one.discipline_label), t('legal.adviser.licence.number', { number: asWritten(one.number) })], locale.value),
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
    about: adviser.value.name,
    note: adviser.value.signs_in_as,
    body: [t('legal.adviser.vouch.body'), ...adviser.value.vouching.linked.map((one) => inLocale(one, 'text', locale.value))].join(' '),
    action: t('legal.adviser.vouch.act'),
    said: t('legal.adviser.vouch.said'),
    fields: [{ key: 'how', type: 'long', label: t('legal.adviser.vouch.how'), hint: t('legal.adviser.vouch.howHint'), required: true }],
    send: (body) => api.vouch(id.value, body),
});

const takeWordBack = () => ({
    title: t('legal.adviser.vouch.takeBack'),
    about: adviser.value.name,
    note: adviser.value.signs_in_as,
    body: t('legal.adviser.vouch.takeBackBody', { name: asWritten(adviser.value.name) }),
    action: t('legal.adviser.vouch.takeBack'),
    danger: true,
    said: t('legal.adviser.vouch.takenBack'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.takeVouchingBack(id.value, body),
});

/* ── What a signature of theirs rests on ───────────────────────────────────────────────── */

/** The fields a signature of theirs counts in today, as the server says it. */
const signs = computed(() => (!adviser.value.active
    ? t('legal.adviser.blocked')
    : adviser.value.may_sign_in.length > 0
        ? formatList(meta.value.choices.disciplines.filter(({ key }) => adviser.value.may_sign_in.includes(key)).map(name), locale.value)
        : t('legal.adviser.signs.nothing')));
const licence = computed(() => adviser.value.standings.find(({ state }) => state === 'current') ?? null);

/** From the invitation to the licence. The first that is missing is where it stands, whatever was done after it. */
const way = computed(() => {
    const { given, ended } = adviser.value.vouching;
    const lapsed = isWaited.value && invitation.value.state !== 'open';
    const all = [
        invitation.value && { key: 'invited', name: t('legal.adviser.signs.invited'), when: when(invitation.value.invited_at), note: invitation.value.invited_by, isDone: true },
        { key: 'opened', name: t('legal.adviser.signs.opened'), when: invitation.value?.accepted_at ? when(invitation.value.accepted_at) : null, stateName: isWaited.value ? name(invitation.value.state_label) : null, isDone: !isWaited.value, isLate: lapsed },
        { key: 'confirmed', name: t('legal.adviser.signs.confirmed'), when: given[0] ? when(given[0].at) : null, note: given[0]?.by ?? null, isDone: given.length > 0, isLate: ended !== null },
        { key: 'licence', name: t('legal.adviser.signs.licence'), when: licence.value?.valid_until ? t('legal.adviser.untilWhen', { date: day(licence.value.valid_until) }) : null, note: licence.value && name(licence.value.discipline_label), isDone: licence.value !== null, isLate: adviser.value.standings.some(({ state }) => state === 'ended') },
    ].filter(Boolean);
    const here = all.findIndex(({ isDone }) => !isDone);

    return all.map(({ isDone, isLate, ...one }, n) => ({ ...one, state: isDone ? 'done' : isLate ? 'late' : n === here ? 'now' : 'ahead' }));
});
/** The one step it waits for: what stands beside the way. */
const step = computed(() => (isWaited.value ? 'link' : isConfirmed.value ? (licence.value === null ? 'licence' : null) : 'confirm'));
const mayConfirm = computed(() => meta.value.cannot_vouch.length === 0);
const whose = computed(() => ({ rows: confirmed.value, besides: besides.value, note: inLocale(meta.value.vouching_note, 'text', locale.value), mayConfirm: mayConfirm.value, mayTakeBack: isConfirmed.value }));

const renewed = computed(() => (link.value ? inLocale(link.value.meta.note, 'text', locale.value) : null));
</script>

<template>
  <LegalPage :title="adviser?.name ?? t('legal.adviser.title')" :subtitle="adviser?.role ? name(adviser.role) : null">
    <template v-if="adviser?.active" #actions>
      <UiButton :variant="step === null ? 'primary' : 'secondary'" @click="engage">{{ t('legal.adviser.engage.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.adviser.notFound')" :body="t('legal.adviser.notFoundBody')">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="record.load()" /></template>
      <LeadArea form="step" :label="t('legal.adviser.signs.label')" :statement="signs" :facts="[{ key: 'signs', label: t('legal.adviser.signsInAs'), text: adviser.signs_in_as, isWord: true }]" class="signs" :rows="[180, 120]">
        <Stations :items="way" :label="t('legal.adviser.signs.way')" hue="teal" />
        <template #beside="{ grips }">
          <Tile v-if="step === 'link'" rank="signal" :title="t('legal.adviser.signs.link')" :grips="grips" :wide="12">
            <p class="next">{{ name(invitation.state_label) }}</p>
            <p class="next__why">{{ isolateFigures(t(`legal.adviser.invite.${invitation.state}`, { at: when(invitation.expires_at) })) }}</p>
            <RefusalNote :reasons="act.refusals.value" />
            <template #foot>
              <div class="acts">
                <UiButton variant="primary" :loading="act.busy.value" @click="again">{{ t('legal.adviser.invite.again') }}</UiButton>
                <UiButton v-if="invitation.state === 'open'" variant="ghost" @click="dialog.ask(takeBack)">{{ t('legal.adviser.invite.takeBack') }}</UiButton>
              </div>
            </template>
          </Tile>
          <Tile v-else-if="step === 'licence'" rank="signal" :title="t('legal.adviser.licence.title')" :grips="grips" :wide="12">
            <!-- One that ran out or has not begun is on record all the same, and says itself why it does not hold. -->
            <p v-for="one in adviser.standings" :key="one.id" class="next__why">{{ inOneLine([asWritten(inLocale(one, 'body', locale)), name(one.state_label)], locale) }}</p>
            <p v-if="adviser.standings.length === 0" class="next__why">{{ t('legal.adviser.licence.none') }}</p>
            <p class="next__why">{{ inLocale(meta.standing_note, 'text', locale) }}</p>
            <template #foot><UiButton variant="primary" :loading="dialog.opening.value === 'licence'" @click="dialog.ask(recordLicence, 'licence')">{{ t('legal.adviser.licence.record') }}</UiButton></template>
          </Tile>
          <WhoseAccount v-else v-bind="whose" :look="{ grips, ...(step === null ? { hue: 'teal' } : mayConfirm ? { rank: 'signal' } : { hue: 'graphite' }) }" @confirm="dialog.ask(vouch)" @take-back="dialog.ask(takeWordBack)" />
        </template>
      </LeadArea>

      <TileGrid>
        <Tile :title="t('legal.adviser.signs.along')" :wide="12">
          <template v-if="step !== 'licence'" #acts>
            <UiButton size="sm" variant="secondary" :loading="dialog.opening.value === 'licence'" @click="dialog.ask(recordLicence, 'licence')">{{ t('legal.adviser.licence.record') }}</UiButton>
          </template>
          <HoldsAlong v-if="along.length > 0" :items="along" :today="meta.today" :label="t('legal.adviser.signs.along')">
            <template #act="{ row }">
              <UiButton v-if="row.of && row.of.state !== 'withdrawn'" size="sm" variant="ghost" :aria-label="calledBy(t('legal.adviser.licence.takeOff'), row.name)" @click="dialog.ask(() => takeOff(row.of))">{{ t('legal.adviser.licence.takeOff') }}</UiButton>
            </template>
          </HoldsAlong>
          <p v-if="adviser.engagements.length === 0" class="lacks">{{ t('legal.adviser.neverEngaged') }}</p>
          <p v-if="adviser.standings.length === 0 && step !== 'licence'" class="lacks">{{ t('legal.adviser.licence.none') }}</p>
          <p v-if="step !== 'licence'" class="lacks">{{ inLocale(meta.standing_note, 'text', locale) }}</p>
        </Tile>
        <WhoseAccount v-if="step === 'licence'" v-bind="whose" @confirm="dialog.ask(vouch)" @take-back="dialog.ask(takeWordBack)" />
      </TileGrid>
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
.signs :deep(.area__figure--words) { padding-block-start: var(--space-3); font-size: var(--type-6); line-height: var(--leading-head); }
.next { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next__why { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.lacks { max-inline-size: 46rem; margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
