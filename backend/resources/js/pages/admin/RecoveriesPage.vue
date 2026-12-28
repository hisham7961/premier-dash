<script setup>
/*
 * Letting colleagues back in who lost their phone and their recovery codes: every recovery that was
 * opened, and the form that opens another.
 *
 * What stands in the reader's own way is said before the form: opening one takes a second factor of
 * their own, and nobody but two others could do the same for them.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import OpenRecovery from '../../components/recovery/OpenRecovery.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import RecoveryLink from '../../components/recovery/RecoveryLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import { isolateFigures } from '../../components/figureText.js';
import { recoveries as api } from '../../api/endpoints.js';
import { formatDateTime } from '../../lib/format.js';
import { lengthOf, toneOf, word } from '../../lib/recoveries.js';
import { useI18n } from '../../i18n/index.js';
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

const columns = computed(() => [
    { key: 'account', label: t('recovery.who'), primary: true },
    { key: 'state', label: t('recovery.state') },
    { key: 'opened_by', label: t('recovery.openedBy') },
    { key: 'opened_at', label: t('recovery.openedAt'), nowrap: true },
    { key: 'ended_at', label: t('recovery.ended'), nowrap: true },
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
    <PageHeader :title="t('recovery.title')" :subtitle="t('recovery.subtitle')">
      <template #actions>
        <UiButton v-if="meta?.has_second_factor" variant="primary" @click="openFor(null)">{{ t('recovery.open') }}</UiButton>
      </template>
    </PageHeader>

    <ResourceState :resource="list" :rows="6">
      <AlertBanner v-if="!meta.has_second_factor" tone="warning" :title="t('recovery.yours.title')" :body="t('recovery.yours.body')">
        <template #actions><router-link to="/settings" class="go">{{ t('recovery.yours.go') }}</router-link></template>
      </AlertBanner>
      <AlertBanner v-else-if="alone" tone="info" :title="t('recovery.alone.title')" :body="alone" />

      <UiCard :padded="false">
        <DataTable
          :columns="columns"
          :rows="rows"
          :empty-text="t('recovery.none')"
          :row-to="(row) => `/admin/recoveries/${row.id}`"
        >
          <template #cell-account="{ row }">
            <router-link :to="`/admin/recoveries/${row.id}`" class="name" @click.stop><bdi>{{ row.account.name }}</bdi></router-link>
            <bdi class="under">{{ row.account.signs_in_as }}</bdi>
          </template>
          <template #cell-state="{ row }"><StatusChip :tone="toneOf(row.state)" :label="word(row.state, locale)" /></template>
          <template #cell-opened_by="{ row }"><bdi>{{ row.opened_by }}</bdi></template>
          <template #cell-opened_at="{ row }">{{ formatDateTime(row.opened_at, locale) }}</template>
          <template #cell-ended_at="{ row }">{{ row.ended_at ? formatDateTime(row.ended_at, locale) : t('recovery.stillOpen') }}</template>
        </DataTable>
        <template v-if="meta.total > meta.per_page" #footer>
          <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
        </template>
      </UiCard>

      <div class="terms">
        <p>{{ isolateFigures(waits) }}</p>
        <UiButton v-if="meta.terms.may_change" size="sm" @click="changing = true">{{ t('recovery.terms.change') }}</UiButton>
      </div>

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
.go { font-weight: 500; font-size: var(--type-1); color: var(--brand-ink); text-decoration-line: underline; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); color: var(--text-muted); overflow-wrap: anywhere; }
.terms { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.terms p { flex: 1 1 20rem; margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
