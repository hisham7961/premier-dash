<script setup>
/*
 * What this person was told, and what they are to be told of.
 *
 * What waits for them to do is on /legal/inbox. This is the record of the notices themselves: each
 * one opens the page it is about, and a matter that needs somebody is taken on here.
 *
 * The count that leads is of what nobody has read yet. The notices stand under the day they came, so that a row needs only
 * its hour, and only what is not ordinary about one is said on it.
 */
import { computed, ref, watch } from 'vue';
import AlertRule from '../components/notices/AlertRule.vue';
import NoticeRow from '../components/notices/NoticeRow.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import Register from '../components/layout/Register.vue';
import ResourceState from '../components/ResourceState.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import Sheet from '../components/layout/Sheet.vue';
import StateBlock from '../components/StateBlock.vue';
import TablePager from '../components/TablePager.vue';
import UiButton from '../components/UiButton.vue';
import WaitingAlerts from '../components/notices/WaitingAlerts.vue';
import WaysToArrive from '../components/notices/WaysToArrive.vue';
import { notifications as api } from '../api/endpoints.js';
import { daysOf, inLanguage, sidesOf } from '../lib/notices.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { useNotices } from '../composables/useNotices.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const auth = useAuthStore();

const tab = ref('inbox');
const tabs = computed(() => [
    { value: 'inbox', label: t('notifications.title') },
    { value: 'rules', label: t('notifications.rules') },
]);

/* ── What this person was told ─────────────────────────────────────────────────────────── */

const page = ref(1);
const perPage = ref(25);
const only = ref('all');
const feed = useResource(() => api.index({ page: page.value, per_page: perPage.value, ...(only.value === 'unread' ? { unread_only: 1 } : {}) }));
const items = computed(() => feed.data.value?.data ?? []);
const days = computed(() => daysOf(items.value, { t, locale: locale.value }));
const meta = computed(() => feed.data.value?.meta ?? null);
const waiting = computed(() => meta.value?.waiting ?? []);
/** Every one of them, not only those on this page. */
const unread = computed(() => meta.value?.unread ?? null);
/** How many there are at all is known only while none is left out. */
const lenses = computed(() => [
    { key: 'all', label: t('notifications.all'), held: only.value === 'all' ? meta.value?.total ?? null : null },
    { key: 'unread', label: t('notifications.isUnread') },
]);

watch([page, perPage, only], () => feed.load(), { immediate: true });

function resize(size) {
    page.value = 1;
    perPage.value = size;
}

function narrow(to) {
    page.value = 1;
    only.value = to;
}

async function markAllRead() {
    try {
        await api.markRead({ all: true });
        await feed.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

const { open, takeOn, busyWith, refusedOn } = useNotices(() => feed.load());

/* ── What they are to be told of ───────────────────────────────────────────────────────── */

const rules = useResource(() => api.rules());
watch(tab, () => { if (tab.value === 'rules' && !rules.data.value) rules.load(); });
const ways = computed(() => rules.data.value?.meta.channels ?? []);
const alerts = computed(() => rules.data.value?.data ?? []);
const offered = computed(() => alerts.value.filter((entry) => entry.configurable));
const off = computed(() => offered.value.filter((entry) => !entry.enabled));
const sides = computed(() => sidesOf(offered.value, { t }));
const alwaysOn = computed(() => alerts.value.filter((entry) => !entry.configurable));
</script>

<template>
  <PageBody>
    <PageHeader :title="t('notifications.title')">
      <template #actions>
        <!-- What an adviser is told follows from their engagement, and is not theirs to arrange. -->
        <SegmentedTabs v-if="!auth.isFromOutside" v-model="tab" :options="tabs" :aria-label="t('notifications.title')" />
      </template>
    </PageHeader>

    <ResourceState v-if="tab === 'inbox'" :resource="feed" :rows="6">
      <Register :label="t('notifications.title')" :noun="t('notifications.isUnread')" :held="unread" :lenses="lenses" :on="only" @lens="narrow">
        <template v-if="unread > 0" #acts><UiButton @click="markAllRead">{{ t('notifications.markAllRead') }}</UiButton></template>

        <WaitingAlerts v-if="waiting.length > 0" :waiting="waiting" />
        <StateBlock v-if="items.length === 0" state="empty" :body="t('notifications.empty')" />
        <section v-for="day in days" :key="day.key" class="day" :aria-label="day.name">
          <h2 class="day__name"><bdi>{{ day.name }}</bdi></h2>
          <ul class="day__rows">
            <NoticeRow
              v-for="item in day.items"
              :key="item.id"
              :item="item"
              :busy="busyWith(item)"
              :refusals="refusedOn(item)"
              @open="open(item, $event)"
              @take-on="takeOn(item)"
            />
          </ul>
        </section>
        <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" @page="page = $event" @per-page="resize" /></template>
      </Register>
    </ResourceState>

    <ResourceState v-else :resource="rules" :rows="8">
      <WaysToArrive :ways="ways" :quiet-hours="rules.data.value.meta.default_quiet_hours" />

      <!-- What was switched off leads: it is what this person will not hear of. -->
      <Register :label="t('notifications.rules')" :noun="t('notifications.off')" :held="off.length" :notes="[t('notifications.rulesHint')]">
        <section v-for="side in sides" :key="side.key" class="side" :aria-label="side.name">
          <h2 class="side__name">{{ side.name }}</h2>
          <ul class="side__rules">
            <AlertRule v-for="entry in side.entries" :key="entry.type" :entry="entry" :ways="ways" @saved="rules.load()" />
          </ul>
        </section>
      </Register>

      <Sheet v-if="alwaysOn.length > 0" :title="t('notifications.alwaysOn')" :notes="[t('notifications.alwaysOnWhy')]">
        <dl class="always">
          <div v-for="entry in alwaysOn" :key="entry.type">
            <dt>{{ inLanguage(entry, 'name', locale) }}</dt>
            <dd>{{ inLanguage(entry, 'description', locale) }}</dd>
          </div>
        </dl>
      </Sheet>
    </ResourceState>
  </PageBody>
</template>

<style scoped>
/* The day at one side and its notices at the other, so that the eye goes down the days and stops at one. */
.day { display: grid; grid-template-columns: 9rem minmax(0, 1fr); gap: 0 var(--space-4); padding: var(--space-3) var(--table-inset); }
.day:first-of-type { padding-block-start: var(--space-5); }
.day:last-of-type { padding-block-end: var(--space-5); }
.day__name { position: sticky; inset-block-start: 88px; align-self: start; margin: 0; padding-block: var(--space-2); font-size: var(--type-2); font-weight: 400; line-height: var(--leading-body); }
.day__rows { display: grid; gap: var(--space-2); min-width: 0; margin: 0; padding: 0; list-style: none; }

.side { display: grid; grid-template-columns: 9rem minmax(0, 1fr); gap: var(--space-3) var(--space-4); padding: var(--space-5) var(--table-inset); }
.side__name { margin: 0; padding-block: var(--space-1); font-size: var(--type-2); font-weight: 400; line-height: var(--leading-body); }
.side__rules { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5) var(--space-6); min-width: 0; margin: 0; padding: 0; list-style: none; }

.always { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: var(--space-2) var(--table-inset) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.always dt { font-size: var(--type-2); font-weight: 400; }
.always dd { margin: 0; color: var(--text-3); }

@media (max-width: 900px) {
    .day, .side { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-4); }
    .day__name, .side__name { position: static; font-weight: 500; }
}
</style>
