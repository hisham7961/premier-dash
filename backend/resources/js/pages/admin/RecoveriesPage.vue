<script setup>
/*
 * Letting colleagues back in who lost their phone and their recovery codes: every recovery that was
 * opened, and the form that opens another.
 *
 * What leads is how long a link waits before it opens, drawn: it is what protects everybody here. In its shoulder stands what is to
 * be done first, which is a second factor of the reader's own where they have none. In the list the ones that are still open stand
 * first, because each of them waits for somebody; then those whose time ran out, with the act that ends them; then what is over.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActDialog from '../../components/legal/ActDialog.vue';
import ActForm from '../../components/legal/ActForm.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenRecovery from '../../components/recovery/OpenRecovery.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import RecoveryLink from '../../components/recovery/RecoveryLink.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import WaitGate from '../../components/recovery/WaitGate.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { recoveries as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { lengthOf, toneOf, word } from '../../lib/recoveries.js';
import { useI18n } from '../../i18n/index.js';
import { useAct } from '../../composables/useAct.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { params, setPage, setPerPage } = useListQuery({ onChange: () => list.load() });
const list = useResource((signal) => api.list(params(), signal));
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

const at = (moment) => formatDateTime(moment, locale.value);
const line = (row) => ({
    key: row.id,
    name: asWritten(row.account.name),
    to: `/admin/recoveries/${row.id}`,
    about: [
        t('recovery.openedByAt', { name: asWritten(row.opened_by), at: at(row.opened_at) }),
        row.ended_at ? t('recovery.endedOn', { at: at(row.ended_at) }) : null,
    ],
    state: word(row.state, locale.value),
    tone: toneOf(row.state),
});
/** Its time ran out and nobody ended it: the account stays shut until somebody does. */
const hasExpired = (row) => !row.ended_at && row.state?.code === 'expired';
/** Each that is open waits for somebody, so they come first; then what only waits to be withdrawn; what is over is there to be looked up. */
const parts = computed(() => [
    { key: 'open', label: t('recovery.stillOpen'), note: null, rows: rows.value.filter((row) => !row.ended_at && !hasExpired(row)).map(line) },
    { key: 'expired', label: t('recovery.expired'), note: t('recovery.expiredNote'), rows: rows.value.filter(hasExpired).map(line) },
    { key: 'over', label: t('recovery.over'), note: null, rows: rows.value.filter((row) => row.ended_at).map(line) },
].filter((part) => part.rows.length > 0));

const { busy, refusals, run, forget } = useAct();
const withdrawing = ref(null);

function askToWithdraw(row) {
    forget();
    withdrawing.value = row;
}

async function withdraw() {
    if (!await run(() => api.withdraw(withdrawing.value.key))) return;
    withdrawing.value = null;
    ui.toast(t('recovery.one.withdrawn'), 'success');
    await list.load();
}

const gates = computed(() => [
    { key: 'usual', minutes: meta.value.terms.wait_minutes, length: lengthOf(meta.value.terms.wait_minutes, tn), name: t('recovery.gate.usual') },
    { key: 'longer', minutes: meta.value.terms.wait_minutes_privileged, length: lengthOf(meta.value.terms.wait_minutes_privileged, tn), name: t('recovery.gate.longer') },
]);

/** Fewer than two others leave this reader with no way back into their own account. */
const alone = computed(() => {
    if (!meta.value?.has_second_factor || meta.value.others_who_can > 1) return null;

    return t(meta.value.others_who_can === 1 ? 'recovery.alone.one' : 'recovery.alone.nobody');
});

const waits = computed(() => t('recovery.terms.waits', {
    wait: lengthOf(meta.value.terms.wait_minutes, tn),
    longer: lengthOf(meta.value.terms.wait_minutes_privileged, tn),
}));

/* ── Opening one ────────────────────────────────────────────────────────────────────────── */

const opening = ref(false);
const person = ref(null);

function openFor(whom) {
    person.value = whom;
    opening.value = true;
}

/** The answer with the link in it, where nobody else has to agree. Held until it is closed, and then gone. */
const made = ref(null);

function opened(answer) {
    if (answer.meta?.link) {
        made.value = answer;

        return;
    }

    ui.toast(t('recovery.openedWaiting'), 'success');
    router.push(`/admin/recoveries/${answer.data.id}`);
}

function handedOver() {
    const { id } = made.value.data;
    made.value = null;
    router.push(`/admin/recoveries/${id}`);
}

/* ── How long a link waits ──────────────────────────────────────────────────────────────── */

const changing = ref(false);
const termFields = computed(() => {
    const { least } = meta.value.terms;
    const minutes = (key, label) => ({ key, type: 'number', required: true, label: t(label), hint: t('recovery.terms.atLeast', { n: least[key] }) });

    return [minutes('wait_minutes', 'recovery.terms.wait'), minutes('wait_minutes_privileged', 'recovery.terms.longer')];
});

onMounted(async () => {
    await list.load();
    // From the list of users, about somebody on it.
    const asked = Number(route.query.person);
    if (!asked || !meta.value?.has_second_factor) return;
    const found = await api.people({ id: asked }).catch(() => null);
    if (found?.data?.[0]) openFor(found.data[0]);
});
</script>

<template>
  <PageBody>
    <PageHeader :title="t('recovery.title')" />

    <ResourceState :resource="list" :rows="6">
      <Gripping form="step" :rows="[190, 170]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('recovery.waitTitle')" :wide="12" :grips="grips">
            <div class="wait">
              <WaitGate :waits="gates" />
              <p class="tells">{{ isolateFigures(waits) }}</p>
              <UiButton v-if="meta.terms.may_change" class="change" @click="changing = true">{{ t('recovery.terms.change') }}</UiButton>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <!-- Without it nothing on this page can be done, so it is the one thing on lime and the way out. -->
          <Tile v-if="!meta.has_second_factor" rank="signal" :title="t('recovery.first')" :wide="12" :grips="grips">
            <p class="says">{{ t('recovery.yours.title') }}</p>
            <p class="tells">{{ t('recovery.yours.body') }}</p>
            <UiButton class="at-foot" variant="primary" @click="router.push('/settings')">{{ t('recovery.yours.go') }}</UiButton>
          </Tile>
          <Tile v-else hue="teal" :title="t('recovery.open')" :wide="12" :grips="grips">
            <p class="tells">{{ t('recovery.subtitle') }}</p>
            <UiButton class="at-foot" variant="primary" icon="plus" @click="openFor(null)">{{ t('recovery.open') }}</UiButton>
          </Tile>
        </template>
        <Tile v-if="alone" hue="amber" :title="t('recovery.yourOwn')" :wide="12">
          <p class="says">{{ t('recovery.alone.title') }}</p>
          <p class="tells">{{ alone }}</p>
        </Tile>
        <Tile v-else-if="!meta.has_second_factor" hue="petrol" :title="t('recovery.whatFor')" :wide="12"><p class="tells">{{ t('recovery.subtitle') }}</p></Tile>
      </Gripping>

      <Sheet :title="t('recovery.title')">
        <NothingYet v-if="rows.length === 0" class="none" :text="t('recovery.none')" />
        <SheetPart v-for="part in parts" :key="part.key" :title="part.label" :note="part.note">
          <RowList bare :rows="part.rows">
            <template v-if="part.key === 'expired'" #acts="{ row }"><UiButton :aria-label="`${t('recovery.one.withdraw')}: ${row.name}`" @click="askToWithdraw(row)">{{ t('recovery.one.withdraw') }}</UiButton></template>
          </RowList>
        </SheetPart>
        <template v-if="meta.total > meta.per_page" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Sheet>

      <ActDialog
        :open="withdrawing !== null"
        size="sm"
        danger
        :title="t('recovery.one.withdrawTitle')"
        :body="t('recovery.one.ends', { name: withdrawing?.name ?? '' })"
        :action="t('recovery.one.withdraw')"
        :busy="busy"
        :refusals="refusals"
        @close="withdrawing = null"
        @done="withdraw"
      />
      <OpenRecovery :open="opening" :meta="meta" :person="person" @opened="opened" @close="opening = false" />
      <ActForm
        :open="changing"
        size="sm"
        :title="t('recovery.terms.change')"
        :body="t('recovery.terms.body')"
        :action="t('recovery.terms.save')"
        :said="t('recovery.terms.saved')"
        :fields="termFields"
        :held="meta.terms"
        :send="api.terms"
        @done="list.load()"
        @close="changing = false"
      />
    </ResourceState>

    <RecoveryLink :made="made" @close="handedOver" />
  </PageBody>
</template>

<style scoped>
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.wait { display: grid; gap: var(--space-4); align-content: space-between; flex: 1; }
.tells { margin: 0; max-width: 46rem; line-height: var(--leading-body); color: var(--text-2); }
.says { margin: 0 0 var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.change { justify-self: start; }
.none { padding: var(--space-2) var(--table-inset) var(--space-5); }
</style>
