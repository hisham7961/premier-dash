<script setup>
/*
 * One room of papers for somebody who has no account here: what is in it, whether anybody has agreed
 * to it going out, the links that open it, and what was done through them.
 *
 * What a room cannot do stands above its links, before one is made. A link is made for one person
 * and said once; this platform sends it to nobody. Every act answers with the room as it then
 * stands, and that answer replaces the one on screen.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Desk from '../../components/legal/Desk.vue';
import LifeSpan from '../../components/legal/LifeSpan.vue';
import FactGrid from '../../components/legal/FactGrid.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkOnce from '../../components/legal/LinkOnce.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Paper from '../../components/legal/Paper.vue';
import PutInDialog from '../../components/legal/rooms/PutInDialog.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RoomLog from '../../components/legal/rooms/RoomLog.vue';
import RoomPapers from '../../components/legal/rooms/RoomPapers.vue';
import RoomProof from '../../components/legal/rooms/RoomProof.vue';
import RowList from '../../components/legal/RowList.vue';
import WhoSaw from '../../components/legal/rooms/WhoSaw.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { hasDaysLeft, isLive, LINK_TONES } from '../../lib/dataRoom.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalRooms as api } from '../../api/endpoints.js';
import { roomFields } from '../../components/legal/rooms/roomFields.js';
import { useAct } from '../../composables/useAct.js';
import { useDialog } from '../../composables/useDialog.js';
import { useRecordResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const ui = useUiStore();
const { entityId } = useLegalEntity();
const id = useRecordId('room');
const record = useRecordResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const room = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? null);

const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);
const when = (value) => formatDateTime(value, locale.value);

/**
 * Who looked at what is read off the room's own log, once somebody outside could have come in. Until then there is nothing to read.
 */
const wasOpened = computed(() => room.value !== null && room.value.released_at !== null && room.value.links.length > 0);
/** Whoever a link was made out to, and of them who came in. */
const guests = computed(() => room.value.links.map(({ holder, first_opened_at: came }) => ({ name: holder, came })));
const cameIn = computed(() => guests.value.filter(({ came }) => came));

/** The room as an act left it. */
const changed = (answer) => { record.data.value = answer; };

const live = computed(() => room.value !== null && isLive(room.value));
const isReleased = computed(() => room.value.released_at !== null);
const unreleased = computed(() => room.value.documents.filter((paper) => !paper.released));
const mayRelease = computed(() => live.value && room.value.waiting === null && unreleased.value.length > 0);
const standingLinks = computed(() => room.value.links.filter(({ state }) => state === 'standing'));
/** Nobody has agreed to it yet, and somebody was asked to. */
const waits = computed(() => room.value.waiting !== null && !isReleased.value);

const why = computed(() => {
    const { state, from, until, waiting, ended_by: by, ended_at: at } = room.value;
    if (state === 'ended') return t('legal.room.endedBy', { who: asWritten(by), at: when(at) });
    if (state === 'over') return t('legal.room.lead.over', { date: day(until) });
    if (state === 'not_begun') return t('legal.room.lead.notBegun', { date: day(from) });
    if (state === 'open' && standingLinks.value.length === 0) return t('legal.room.lead.noLink', { date: day(until) });
    if (state === 'open') return tn('legal.room.lead.open', standingLinks.value.length, { date: day(until) });
    if (waiting) return t('legal.room.lead.waiting', { who: asWritten(waiting.asked_by), at: when(waiting.asked_at) });

    return t(room.value.documents.length === 0 ? 'legal.room.lead.empty' : 'legal.room.lead.ready');
});
/** What was released stays open while more is asked for: more documents, a later day, or both. */
const alsoAsked = computed(() => {
    const { waiting, until } = room.value;
    if (!waiting || !isReleased.value) return [];

    const asked = { who: asWritten(waiting.asked_by), at: when(waiting.asked_at) };
    const later = waiting.until !== null && waiting.until !== until;

    return [
        ...(unreleased.value.length > 0 || !later ? [t('legal.room.lead.waitingAgain', asked)] : []),
        ...(later ? [t('legal.room.lead.waitingLater', { ...asked, date: day(waiting.until) })] : []),
    ];
});
const facts = computed(() => [
    { key: 'why', label: t('legal.adviser.why'), value: room.value.ended_reason },
    { key: 'recipient', label: t('legal.room.recipient'), value: room.value.recipient },
    { key: 'purpose', label: t('legal.room.purpose'), value: room.value.purpose },
    { key: 'from', label: t('legal.room.from'), value: day(room.value.from) },
    { key: 'until', label: t('legal.room.until'), value: day(room.value.until), note: name(room.value.zone_label) },
    { key: 'by', label: t('legal.room.madeBy'), value: room.value.made_by },
]);

/* ── The papers ────────────────────────────────────────────────────────────────────────── */

const putting = ref(false);
const act = useAct();
const takeOut = (paper) => act.run(async () => changed(await api.takeOut(entityId.value, id.value, paper.id)));

const dialog = useDialog(changed);
const deciding = ref(null);

const change = () => ({
    title: t('legal.room.change'),
    action: t('app.save'),
    fields: roomFields(t, { today: meta.value.today, latestEnd: day(meta.value.latest_end), zone: name(meta.value.zone_label) }),
    held: { name: room.value.name, recipient: room.value.recipient, purpose: room.value.purpose, from: room.value.from, until: room.value.until },
    send: (body) => api.change(entityId.value, id.value, body),
});

/* ── Letting it go out ─────────────────────────────────────────────────────────────────── */

/** What is said once it was sent: that it is done, or that it waits for somebody. */
const released = (said, waiting = 'legal.room.release.stays') => (answer) => {
    changed(answer);
    ui.toast(t(answer.meta.waits_for_approval ? waiting : said), answer.meta.waits_for_approval ? 'info' : 'success');
};

const releaseTitle = computed(() => t(isReleased.value ? 'legal.room.release.again' : 'legal.room.release.title'));
const release = () => ({
    title: releaseTitle.value,
    body: tn('legal.room.release.body', unreleased.value.length, { recipient: asWritten(room.value.recipient), purpose: asWritten(room.value.purpose), date: day(room.value.until) }),
    action: t(meta.value.agrees_alone ? 'legal.room.release.act' : 'legal.room.release.ask'),
    said: '',
    send: () => api.release(entityId.value, id.value, {}),
    after: isReleased.value ? released('legal.room.release.added') : released('legal.room.release.done', 'legal.room.release.waits'),
});
const extend = () => ({
    title: t('legal.room.extend.title'),
    body: t('legal.room.extend.body'),
    action: t(meta.value.agrees_alone ? 'legal.room.extend.title' : 'legal.room.release.ask'),
    size: 'sm',
    said: '',
    fields: [{ key: 'until', type: 'date', label: t('legal.room.until'), hint: t('legal.room.untilHint', { date: day(meta.value.latest_end), zone: name(meta.value.zone_label) }), required: true }],
    send: (body) => api.release(entityId.value, id.value, body),
    after: released('legal.room.extend.said'),
});

const end = () => ({
    title: t('legal.room.end.title'),
    body: t('legal.room.end.body'),
    action: t('legal.room.end.title'),
    danger: true,
    said: t('legal.room.end.said'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.end(entityId.value, id.value, body),
});

/* ── The links ─────────────────────────────────────────────────────────────────────────── */

const made = ref(null);
const makeLink = () => ({
    title: t('legal.room.link.make'),
    body: t('legal.room.link.body'),
    action: t('legal.room.link.make'),
    said: t('legal.room.link.made'),
    fields: [
        { key: 'holder', type: 'text', label: t('legal.room.link.holder'), hint: t('legal.room.link.holderHint'), required: true, wide: true },
        { key: 'until', type: 'date', label: t('legal.room.link.until'), hint: t('legal.room.link.untilHint', { date: day(room.value.until) }) },
    ],
    send: (body) => api.issueLink(entityId.value, id.value, body),
    after: (answer) => {
        made.value = answer;
        record.load();
    },
});
const takeLinkBack = (link) => ({
    title: t('legal.room.link.takeBack'),
    body: t('legal.room.link.takeBackBody', { who: asWritten(link.holder) }),
    action: t('legal.room.link.takeBack'),
    danger: true,
    size: 'sm',
    send: () => api.takeLinkBack(entityId.value, id.value, link.id),
});

const links = computed(() => room.value.links.map((link) => ({
    key: link.id,
    of: link,
    name: link.holder,
    about: [
        link.state === 'revoked'
            ? t('legal.room.link.revoked', { who: asWritten(link.revoked_by), at: when(link.revoked_at) })
            : t('legal.room.link.untilAt', { at: when(link.expires_at) }),
        link.first_opened_at
            ? t('legal.room.link.opened', { first: when(link.first_opened_at), last: when(link.last_opened_at) })
            : t(link.state === 'standing' ? 'legal.room.link.notOpened' : 'legal.room.link.neverOpened'),
        t('legal.room.link.issued', { who: asWritten(link.issued_by), at: when(link.issued_at) }),
        ...link.in_the_way.map((one) => ({ text: inLocale(one, 'text', locale.value), tone: 'danger' })),
    ],
    state: name(link.state_label),
    tone: LINK_TONES[link.state],
})));

/* Both are long and rarely read, so each is asked for when somebody opens it. */
const looking = ref(false);
</script>

<template>
  <LegalPage :title="room?.name ?? t('legal.room.one')" :subtitle="room ? t('legal.room.for', { recipient: asWritten(room.recipient) }) : null" whose>
    <template v-if="room" #actions>
      <UiButton v-if="live && !isReleased && room.waiting === null" variant="secondary" @click="dialog.ask(change)">{{ t('legal.room.change') }}</UiButton>
      <UiButton v-if="live && isReleased" variant="secondary" @click="dialog.ask(extend)">{{ t('legal.room.extend.title') }}</UiButton>
      <UiButton v-if="live" variant="secondary" @click="dialog.ask(end)">{{ t('legal.room.end.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.room.notFound')" :body="t('legal.room.notFoundBody')">
      <Gripping form="step" :rows="[130, 150]">
        <template #lead="{ grips }">
          <AnswerLead :label="t('legal.room.one')" :statement="waits ? t('legal.adviser.waitsForApproval') : name(room.state_label)" :why="why" :notes="alsoAsked" :grips="grips">
            <template #facts><FactGrid :facts="facts" /></template>
            <LifeSpan :from="room.from" :to="room.until" :near="3" :first-name="t('legal.room.from')" :last-name="t('legal.room.until')" />
          </AnswerLead>
        </template>
        <template v-if="(live && room.waiting) || mayRelease || wasOpened" #beside="{ grips }">
          <Tile v-if="live && room.waiting" rank="signal" :title="t('legal.folder.roomsWait')" :wide="12" :grips="grips">
            <p class="says"><bdi>{{ room.waiting.asked_by }}</bdi></p>
            <div class="acts"><UiButton variant="primary" @click="deciding = room.waiting.approval_id">{{ t(room.waiting.may_decide ? 'legal.approval.decide' : 'legal.approval.look') }}</UiButton></div>
          </Tile>
          <Tile v-else-if="mayRelease" rank="signal" :title="t('legal.folder.nextStep')" :wide="12" :grips="grips">
            <p class="does">{{ isolateFigures(release().body) }}</p>
            <div class="acts"><UiButton variant="primary" @click="dialog.ask(release)">{{ releaseTitle }}</UiButton></div>
          </Tile>
          <!-- Who it was opened for, and who of them came: a room that went out to nobody has no such piece. -->
          <Tile v-else :hue="room.state === 'open' ? 'sky' : null" :title="t('legal.room.seen.entered')" :wide="12" :grips="grips">
            <p class="count"><FigureText :value="cameIn.length" kind="count" /> <span class="count__of">{{ isolateFigures(t('legal.room.seen.ofLinks', { n: formatNumber(guests.length, { locale }) })) }}</span></p>
            <DotCount :count="cameIn.length" :of="guests.length" :lines="1" :hue="room.state === 'open' ? 'chalk' : 'sky'" />
            <p class="came">{{ cameIn.length > 0 ? formatList(cameIn.map(({ name: who }) => asWritten(who)), locale) : t('legal.room.seen.nobody') }}</p>
          </Tile>
        </template>
        <Tile v-if="hasDaysLeft(room)" :title="t(room.state === 'not_begun' ? 'legal.room.from' : 'legal.room.until')" :wide="12"><p class="says"><DaysAway :on="room.state === 'not_begun' ? room.from : room.until" :soon="3" /></p></Tile>
      </Gripping>

      <Desk even>
        <Paper :title="t('legal.room.papers')" :subtitle="isReleased && unreleased.length > 0 ? t('legal.room.paper.someWait') : null">
          <template #actions>
            <UiButton v-if="live" size="sm" variant="secondary" @click="putting = true">{{ t('legal.room.paper.putIn') }}</UiButton>
          </template>
          <NothingYet v-if="room.documents.length === 0" :text="t('legal.room.paper.none')" />
          <RoomPapers v-else :papers="room.documents" :entity="entityId" :over="!live">
            <template #acts="{ paper }">
              <UiButton v-if="live" size="sm" variant="ghost" :disabled="act.busy.value" @click="takeOut(paper)">{{ t('legal.room.paper.takeOut') }}</UiButton>
            </template>
          </RoomPapers>
          <RefusalNote :reasons="act.refusals.value" />
        </Paper>
        <Paper v-if="wasOpened" :title="t('legal.room.seen.title')">
          <WhoSaw :entity="entityId" :room="room" />
        </Paper>
        <template #side>
          <Paper :title="t('legal.room.links')">
            <div class="links">
              <!-- Read before a link is made, so it stands above the button that makes one. -->
              <AlertBanner v-if="live" tone="warning" :title="t('legal.room.limits')" :body="isolateFigures(inLocale(meta.limits, 'text', locale))" />
              <UiButton v-if="live && isReleased" size="sm" variant="primary" @click="dialog.ask(makeLink)">{{ t('legal.room.link.make') }}</UiButton>
              <NothingYet v-if="links.length === 0" :text="t(isReleased || !live ? 'legal.room.link.none' : 'legal.room.link.notYet')" />
              <RowList v-else :rows="links">
                <template #acts="{ row }">
                  <UiButton v-if="row.of.state === 'standing'" size="sm" variant="ghost" @click="dialog.ask(() => takeLinkBack(row.of))">{{ t('legal.room.link.takeBack') }}</UiButton>
                </template>
              </RowList>
            </div>
          </Paper>
        </template>
      </Desk>

      <details class="more">
        <summary>{{ t('legal.room.proof.title') }}</summary>
        <RoomProof :ask="(sha256) => api.proof(entityId, id, sha256)" />
      </details>
      <details class="more" @toggle="looking ||= $event.target.open">
        <summary>{{ t('legal.room.log.title') }}</summary>
        <RoomLog v-if="looking" :load="(params, signal) => api.activity(entityId, id, params, signal)" />
      </details>

      <PutInDialog :open="putting" :entity="entityId" :meta="meta" :send="(body) => api.putIn(entityId, id, body)" @close="putting = false" @done="changed" />
    </RecordState>

    <LegalDialog :dialog="dialog" />
    <ApprovalDialog :approval="deciding" @close="deciding = null" @decided="record.load()" />
    <LinkOnce
      :link="made?.data.link ?? null"
      :title="t('legal.room.link.title', { who: asWritten(made?.data.holder) })"
      :body="made ? t('legal.room.link.untilAt', { at: when(made.data.expires_at) }) : null"
      :note="made ? inLocale(made.meta.passing_it_on, 'text', locale) : null"
      @close="made = null"
    />
  </LegalPage>
</template>

<style scoped>
.says { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.says :deep(.away) { font: inherit; }
.does { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.count { margin: 0 0 var(--space-3); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count__of { font-size: var(--type-3); font-weight: var(--weight-name); color: inherit; opacity: 0.8; }
.came { margin: var(--space-3) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.links { display: grid; gap: var(--space-3); }
.links > .btn { justify-self: start; }
.more summary { width: fit-content; padding-block: var(--space-1); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); cursor: pointer; }
.more[open] summary { margin-block-end: var(--space-2); }
</style>
