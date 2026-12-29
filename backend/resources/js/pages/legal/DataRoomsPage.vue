<script setup>
/*
 * The rooms of papers one legal entity, or every one the reader may open, shares with somebody who
 * has no account here.
 *
 * `?document=` narrows them to the rooms that hold one paper, which is where that paper's page leads.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { companyOf, withCompany } from '../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { hasDaysLeft, ROOM_TONES } from '../../lib/dataRoom.js';
import { inLocale } from '../../lib/bilingual.js';
import { legalRooms as api } from '../../api/endpoints.js';
import { roomFields } from '../../components/legal/rooms/roomFields.js';
import { useDialog } from '../../composables/useDialog.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const { entityId } = useLegalEntity();
const { resource, meta, rows, filters, set, clear, every, address } = useLegalList(
    (entity, params, signal) => api.all(entity, params, signal), ['document'], ['form'], { several: true },
);
const each = computed(() => [
    { key: 'open', label: t('legal.room.openNow') },
    { key: 'preparing', label: t('legal.room.preparing') },
    { key: 'waiting', label: t('legal.adviser.waitsForApproval'), tone: 'warning' },
]);

const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);
const open = (row) => ({ name: 'legal.data-room', params: { room: row.id }, query: { entity: row.legal_entity_id ?? entityId.value } });

const columns = computed(() => withCompany([
    { key: 'room', label: t('legal.room.name'), primary: true, prose: true },
    { key: 'days', label: t('legal.room.until') },
    { key: 'papers', label: t('legal.room.papers'), numeric: true },
    { key: 'links', label: t('legal.room.linksOpen'), numeric: true },
    { key: 'state', label: t('legal.room.state') },
], every.value, t('legal.frame.company')));
/** A room nobody has agreed to yet, and somebody was asked to, waits: that says more than that it is being prepared. */
const standing = (row) => (row.waits_for_approval && row.released_at === null
    ? { tone: 'warning', label: t('legal.adviser.waitsForApproval') }
    : { tone: ROOM_TONES[row.state], label: name(row.state_label) });

const dialog = useDialog((made) => router.push(open(made.data)));
const make = () => ({
    title: t('legal.room.make.title'),
    body: inLocale(meta.value.limits, 'text', locale.value),
    action: t('legal.room.make.act'),
    fields: roomFields(t, { today: meta.value.today, latestEnd: day(meta.value.latest_end), zone: name(meta.value.zone_label) }),
    send: (body) => api.make(entityId.value, body),
});
</script>

<template>
  <LegalPage :title="t('legal.modules.dataRoom')" :subtitle="t('legal.room.subtitle')" entity several :follows="['form']">
    <template v-if="meta && !every" #actions>
      <UiButton variant="primary" @click="dialog.ask(make)">{{ t('legal.room.make.title') }}</UiButton>
    </template>

    <AlertBanner v-if="filters.document" tone="info" :title="t('legal.room.withPaper')">
      <template #actions><UiButton size="sm" variant="secondary" @click="clear">{{ t('legal.room.everyRoom') }}</UiButton></template>
    </AlertBanner>

    <ResourceState :resource="resource" :rows="6">
      <EachCompany v-if="every" :meta="meta" :address="address" :figures="each" />
      <NothingYet v-if="rows.length === 0" :text="t(filters.document ? 'legal.room.noneWithPaper' : 'legal.room.none')" />
      <div v-else class="framed">
        <DataTable :columns="columns" :rows="rows" :row-to="open">
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-room="{ row }">
            <router-link :to="open(row)" class="name" @click.stop><bdi>{{ row.name }}</bdi></router-link>
            <span class="under"><bdi>{{ row.recipient }}</bdi></span>
          </template>
          <template #cell-days="{ row }">
            <span class="cell">
              <bdi>{{ day(row.until) }}</bdi>
              <span v-if="hasDaysLeft(row)" class="under"><DaysAway :on="row.until" :soon="3" /></span>
            </span>
          </template>
          <template #cell-papers="{ row }">{{ formatNumber(row.papers, { locale }) }}</template>
          <template #cell-links="{ row }">{{ formatNumber(row.links_standing, { locale }) }}</template>
          <template #cell-state="{ row }"><StatusChip v-bind="standing(row)" /></template>
        </DataTable>
      </div>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.name { font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.under :deep(.away) { font-size: inherit; }
.cell { display: inline-block; }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
