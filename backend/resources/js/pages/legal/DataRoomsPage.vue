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
import EachCompany from '../../components/legal/EachCompany.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import DotCount from '../../components/layout/DotCount.vue';
import RoomSpans from '../../components/legal/rooms/RoomSpans.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { formatDate, formatNumber } from '../../lib/format.js';
import { ROOM_TONES } from '../../lib/dataRoom.js';
import { today } from '../../lib/legalRisk.js';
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

/** A room nobody has agreed to yet, and somebody was asked to, waits: that says more than that it is being prepared. */
const standing = (row) => (row.waits_for_approval && row.released_at === null
    ? { tone: 'warning', label: t('legal.adviser.waitsForApproval') }
    : { tone: ROOM_TONES[row.state], label: name(row.state_label) });

const waiting = computed(() => rows.value.filter((row) => row.waits_for_approval && row.released_at === null));
const standsOpen = computed(() => rows.value.filter(({ state }) => state === 'open'));
const links = computed(() => standsOpen.value.reduce((sum, row) => sum + row.links_standing, 0));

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
      <Gripping v-else form="step" :rows="[110, 200]" :wide="8">
        <template #lead="{ grips }">
          <AnswerLead :label="t('legal.folder.roomDays')" :grips="grips"><RoomSpans :rooms="rows" :today="meta.today ?? today()" :open="open" :says="(row) => standing(row).label" :several="every" /></AnswerLead>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="waiting.length > 0" rank="signal" :title="t('legal.folder.roomsWait')" :to="waiting.length === 1 ? open(waiting[0]) : null" :wide="12" :grips="grips">
            <p v-for="row in waiting" :key="row.id" class="says"><OpenableName :to="open(row)"><bdi>{{ row.name }}</bdi></OpenableName></p>
          </Tile>
          <Tile v-else :hue="standsOpen.length > 0 ? 'sky' : 'graphite'" :title="t('legal.folder.roomsNow')" :wide="12" :grips="grips"><p class="count">{{ formatNumber(standsOpen.length, { locale }) }}</p></Tile>
        </template>
        <Tile v-if="standsOpen.length > 0" :hue="waiting.length > 0 ? 'sky' : null" :title="t(waiting.length > 0 ? 'legal.folder.roomsNow' : 'legal.room.linksOpen')" :wide="12">
          <p v-if="waiting.length > 0" class="count">{{ formatNumber(standsOpen.length, { locale }) }}</p>
          <DotCount :count="links" :lines="2" />
          <p>{{ t('legal.room.linksOpen') }} <b>{{ formatNumber(links, { locale }) }}</b></p>
        </Tile>
      </Gripping>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.count { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says :deep(a) { color: inherit; }
</style>
