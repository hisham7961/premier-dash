<script setup>
/*
 * Who is engaged for the chosen entity, or for every one the reader may open: those a second person
 * has yet to agree to, those who can open its records today, and those who no longer can.
 *
 * `?adviser=` comes from an adviser's own page and opens the form with them in it.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AdvisorTabs from '../../components/legal/advisors/AdvisorTabs.vue';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import EngageDialog from '../../components/legal/advisors/EngageDialog.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import HoldsAlong from '../../components/legal/advisors/HoldsAlong.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MayBeGiven from '../../components/legal/advisors/MayBeGiven.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import WaitsUnder from '../../components/legal/advisors/WaitsUnder.vue';
import { asWritten, calledBy, inLocale, inOneLine } from '../../lib/bilingual.js';
import { companyOf } from '../../lib/everyCompany.js';
import { counted } from '../../lib/legalRisk.js';
import { daysText } from '../../lib/legalProducts.js';
import { dayOn, formatDate, formatDateRange, formatDateTime, formatList } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalAdvisers as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const { entity, entityId } = useLegalEntity();

const register = useLegalList((whose, params, signal) => api.engagements(whose, params, signal), [], ['form'], { several: true });
const { resource: list, rows, every } = register;
const meta = computed(() => list.data.value?.meta ?? null);
const each = computed(() => [
    { key: 'running', label: t('legal.adviser.engagedNow') },
    { key: 'asked_for', label: t('legal.adviser.waitsForApproval'), tone: 'warning' },
]);
const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);

const current = computed(() => rows.value.filter(({ state }) => ['standing', 'not_begun'].includes(state)));
const over = computed(() => rows.value.filter(({ state }) => ['ended', 'revoked'].includes(state)));

const open = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });
const whom = (one) => inOneLine([name(one.discipline_label), every.value && companyOf(one, locale.value)], locale.value);
const days = (from, until) => Math.round((Date.parse(`${until}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);

/* ── Those that wait for a second person ───────────────────────────────────────────────── */

const deciding = ref(null);
const named = (keys) => formatList([...meta.value.choices.areas, ...meta.value.choices.categories].filter(({ key }) => keys.includes(key)).map(name), locale.value);
const waiting = computed(() => (meta.value?.waiting ?? []).map((one) => ({
    key: one.approval_id,
    name: one.adviser,
    company: every.value ? companyOf(one, locale.value) : null,
    days: formatDateRange(one.from, one.until, locale.value),
    purpose: one.purpose,
    opens: t('legal.adviser.asksToOpen', { what: named([...one.areas, ...one.opens]) }),
    asked: t('legal.adviser.askedBy', { who: asWritten(one.asked_by), date: day(one.asked_at) }),
    may: one.may_decide,
    act: t(one.may_decide ? 'legal.approval.decide' : 'legal.approval.look'),
})));
/** Lime is for a step this reader can take: where none of them is theirs, they only wait. */
const isMine = computed(() => waiting.value.some(({ may }) => may));

/** What waits under those that stand: what is asked of us first, and what we asked them. */
const waits = computed(() => ['requests', 'reviews'].map((what) => ({
    what,
    rows: current.value.filter((one) => one.waiting[what] > 0).map((one) => ({ key: one.id, name: one.adviser.name, to: open(one), says: tn(what === 'requests' ? 'legal.adviser.waitsForUs' : 'legal.adviser.waitsForThem', one.waiting[what]) })),
})).filter(({ rows }) => rows.length > 0));
/* ── What each may be given ────────────────────────────────────────────────────────────── */

const engagements = computed(() => [
    ...current.value.map((one) => ({
        ...one,
        key: one.id,
        name: one.adviser.name,
        to: open(one),
        about: whom(one),
        isPlan: one.state !== 'standing',
        far: one.state === 'standing' ? daysText(days(meta.value.today, one.until), { t, tn }) : name(one.state_label),
        days: one.state === 'standing' ? t('legal.adviser.untilWhen', { date: day(one.until) }) : formatDateRange(one.from, one.until, locale.value),
        // Beside what waits for approval it has a piece of its own.
        waits: waiting.value.length > 0 ? [] : waits.value.flatMap(({ what, rows: those }) => those.filter(({ key }) => key === one.id).map(({ says }) => ({ says, ours: what === 'requests' }))),
    })),
    // Told in full on the piece beside; here it is the column of what agreeing to it would open.
    ...(meta.value?.waiting ?? []).map((one) => ({ ...one, key: `asked-${one.approval_id}`, name: one.adviser, to: null, about: every.value ? companyOf(one, locale.value) : null, purpose: null, isPlan: true, far: t('legal.adviser.waitsForApproval'), days: '' })),
]);

/* ── Those that are over ───────────────────────────────────────────────────────────────── */

const past = computed(() => over.value.map((one) => ({
    key: one.id,
    name: one.adviser.name,
    to: open(one),
    under: whom(one),
    note: [ended(one), one.ended_because && asWritten(one.ended_because)].filter(Boolean).join(' '),
    from: one.from,
    until: (one.ended_at ? dayOn(one.ended_at) : null) ?? one.until,
    looks: 'over',
    days: formatDateRange(one.from, one.until, locale.value),
})));
const ended = (one) => (one.ended_by
    ? t('legal.adviser.endedBy', { who: asWritten(one.ended_by), at: formatDateTime(one.ended_at, locale.value) })
    : t('legal.adviser.ranOut', { date: day(one.until) }));

/* ── Engaging one ──────────────────────────────────────────────────────────────────────── */

const engaging = ref(false);
const adviser = computed(() => Number(route.query.adviser) || null);
watch([adviser, meta], ([wanted, known]) => { if (wanted !== null && known !== null && !every.value) engaging.value = true; }, { immediate: true });

function close() {
    engaging.value = false;
    const { adviser: _, ...query } = route.query;
    if (adviser.value !== null) router.replace({ query });
}

function engaged(answer) {
    ui.toast(t(answer.data === null ? 'legal.adviser.engage.waits' : 'legal.adviser.engage.done'), answer.data === null ? 'info' : 'success');
    list.load();
}

const whose = computed(() => entity.value && (entity.value.display_name || entity.value.name));
</script>

<template>
  <LegalPage :title="t('legal.adviser.tabs.engagements')" :subtitle="t('legal.adviser.engagementsSubtitle')" entity several :follows="['form']">
    <template v-if="meta && !every" #actions>
      <UiButton variant="primary" @click="engaging = true">{{ t('legal.adviser.engage.title') }}</UiButton>
    </template>
    <AdvisorTabs />
    <ResourceState :resource="list">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="list.load()" /></template>
      <NothingYet v-if="engagements.length === 0 && over.length === 0 && !every" :text="t('legal.adviser.nobodyEngaged')" />
      <LeadArea
        v-else form="step" :beside-first="waiting.length > 0 && isMine" :label="t('legal.adviser.engagedNow')" kind="count" :rows="[190, 120]"
        :metric="engagements.length > 0 ? counted(current.length) : null" :statement="engagements.length > 0 ? null : t('legal.adviser.lead.nobody')"
      >
        <MayBeGiven v-if="engagements.length > 0" :engagements="engagements" :choices="meta.choices" />
        <template v-if="waiting.length > 0" #beside="{ grips }">
          <Tile :rank="isMine ? 'signal' : null" :hue="isMine ? null : 'graphite'" :title="t('legal.adviser.waitsForApproval')" :grips="grips" :wide="12">
            <ul class="asked">
              <li v-for="(one, n) in waiting" :key="one.key">
                <p class="asked__who"><bdi>{{ one.name }}</bdi></p>
                <p v-if="one.company">{{ one.company }}</p>
                <p class="asked__days">{{ isolateFigures(one.days) }}</p>
                <p class="asked__for"><bdi>{{ one.purpose }}</bdi></p>
                <p>{{ one.opens }}</p>
                <p>{{ isolateFigures(one.asked) }}</p>
                <UiButton class="asked__act" :variant="n === 0 && one.may ? 'primary' : 'secondary'" :aria-label="calledBy(one.act, one.name)" @click="deciding = one.key">{{ one.act }}</UiButton>
              </li>
            </ul>
            <template #foot><p class="asked__why">{{ t('legal.adviser.waitsForApprovalBody') }}</p></template>
          </Tile>
        </template>
        <template v-if="waiting.length > 0 && waits.length > 0" #others>
          <Tile hue="sky" :title="t('legal.adviser.waiting')" :wide="12"><WaitsUnder :groups="waits" /></Tile>
        </template>
      </LeadArea>

      <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />

      <FoldedPart v-if="past.length > 0" :label="tn('legal.adviser.overCount', past.length)" :says="t('legal.adviser.overSays')">
        <HoldsAlong :items="past" :today="meta.today" :label="tn('legal.adviser.overCount', past.length)" hue="graphite" />
      </FoldedPart>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
    </ResourceState>

    <EngageDialog v-if="meta && !every" :open="engaging" :entity="entityId" :whose="whose" :meta="meta" :adviser="adviser" @close="close" @done="engaged" />
    <ApprovalDialog :approval="deciding" @close="deciding = null" @decided="list.load()" />
  </LegalPage>
</template>

<style scoped>
.asked { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.asked li { display: grid; justify-items: start; font-size: var(--type-1); line-height: var(--leading-body); }
.asked p { margin: 0; }
.asked .asked__who { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.asked .asked__days { font-weight: var(--weight-name); }
.asked .asked__for { margin-block: var(--space-2); font-size: var(--type-2); }
.asked__act { margin-block-start: var(--space-3); }
.asked__why { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
