<script setup>
/*
 * Letting colleagues back in who lost their phone and their recovery codes: every recovery that was
 * opened, and the form that opens another.
 *
 * The ones that are still open stand first, because each of them waits for somebody; what is over follows. What stands in
 * the reader's own way is said before the form: opening one takes a second factor of their own. That nobody but two others
 * could do the same for them stands under the list with how long a link waits, which is set once and read for years.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenRecovery from '../../components/recovery/OpenRecovery.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import RecoveryLink from '../../components/recovery/RecoveryLink.vue';
import Register from '../../components/layout/Register.vue';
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
/** Each that is open waits for somebody, so they come first; what is over is there to be looked up. */
const parts = computed(() => [
    { key: 'open', label: t('recovery.stillOpen'), rows: rows.value.filter((row) => !row.ended_at).map(line) },
    { key: 'over', label: t('recovery.over'), rows: rows.value.filter((row) => row.ended_at).map(line) },
].filter((part) => part.rows.length > 0));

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
      <!-- Without it nothing on this page can be done, so it stands before the list and is the way out. -->
      <section v-if="!meta.has_second_factor" class="first on-signal">
        <h2>{{ t('recovery.yours.title') }}</h2>
        <p>{{ t('recovery.yours.body') }}</p>
        <router-link to="/settings" class="first__go">{{ t('recovery.yours.go') }}</router-link>
      </section>

      <Register :label="t('recovery.title')" :noun="t('recovery.title')" :held="meta.total" :notes="[t('recovery.subtitle')]">
        <template v-if="meta.has_second_factor" #acts><UiButton variant="primary" @click="openFor(null)">{{ t('recovery.open') }}</UiButton></template>
        <div class="ground">
          <NothingYet v-if="rows.length === 0" :text="t('recovery.none')" />
          <section v-for="part in parts" :key="part.key">
            <h2 class="ground__part">{{ part.label }}</h2>
            <RowList bare :rows="part.rows" />
          </section>
        </div>
        <template v-if="meta.total > meta.per_page" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Register>

      <Sheet>
        <SheetPart v-if="alone" beside :title="t('recovery.yourOwn')">
          <p class="tells"><strong>{{ t('recovery.alone.title') }}.</strong> {{ alone }}</p>
        </SheetPart>
        <SheetPart beside :title="t('recovery.waitTitle')">
          <p class="tells">{{ isolateFigures(waits) }}</p>
          <UiButton v-if="meta.terms.may_change" class="change" size="sm" @click="changing = true">{{ t('recovery.terms.change') }}</UiButton>
        </SheetPart>
      </Sheet>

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
.first { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-5) var(--space-5) var(--space-6); border-radius: var(--corner-tile); }
.first > * { margin: 0; max-width: 46rem; }
.first h2 { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first .first__go { display: inline-flex; align-items: center; min-height: 44px; margin-block-start: var(--space-2); padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--now); color: var(--on-now); font-weight: var(--weight-name); text-decoration: none; }
.ground { display: grid; gap: var(--space-5); padding: var(--space-4) var(--space-5); background: var(--tile); border-radius: var(--corner-tile); --control-ground: var(--up); }
.ground__part { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
.tells { margin: 0; max-width: 46rem; line-height: var(--leading-body); color: var(--text-2); }
.tells strong { font-weight: 500; color: var(--text); }
.change { margin-block-start: var(--space-3); }
</style>
