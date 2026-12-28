<script setup>
/*
 * What this person was told, and what they are to be told of.
 *
 * What waits for them to do is on /legal/inbox. This is the record of the notices themselves: each
 * one opens the page it is about, and a matter that needs somebody is taken on here.
 */
import { computed, ref, watch } from 'vue';
import AlertRule from '../components/notices/AlertRule.vue';
import NoticeRow from '../components/notices/NoticeRow.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import PageSection from '../components/PageSection.vue';
import ResourceState from '../components/ResourceState.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import TablePager from '../components/TablePager.vue';
import UiButton from '../components/UiButton.vue';
import WaitingAlerts from '../components/notices/WaitingAlerts.vue';
import WaysToArrive from '../components/notices/WaysToArrive.vue';
import { notifications as api } from '../api/endpoints.js';
import { inLanguage } from '../lib/notices.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { useNotices } from '../composables/useNotices.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';

const { t, tn, locale } = useI18n();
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
const feed = useResource(() => api.index({ page: page.value, per_page: perPage.value }));
const items = computed(() => feed.data.value?.data ?? []);
const meta = computed(() => feed.data.value?.meta ?? null);
const waiting = computed(() => meta.value?.waiting ?? []);
/** Every one of them, not only those on this page. */
const unread = computed(() => meta.value?.unread ?? 0);

watch([page, perPage], () => feed.load(), { immediate: true });

function resize(size) {
    page.value = 1;
    perPage.value = size;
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
const alwaysOn = computed(() => alerts.value.filter((entry) => !entry.configurable));
</script>

<template>
  <PageBody>
    <PageHeader :title="t('notifications.title')">
      <template #actions>
        <StatusChip v-if="unread > 0" tone="brand" :label="tn('notifications.unread', unread)" />
        <UiButton v-if="tab === 'inbox' && unread > 0" size="sm" @click="markAllRead">{{ t('notifications.markAllRead') }}</UiButton>
        <!-- What an adviser is told follows from their engagement, and is not theirs to arrange. -->
        <SegmentedTabs v-if="!auth.isFromOutside" v-model="tab" :options="tabs" />
      </template>
    </PageHeader>

    <template v-if="tab === 'inbox'">
      <ResourceState :resource="feed" :rows="6">
        <WaitingAlerts v-if="waiting.length > 0" :waiting="waiting" />
        <StateBlock v-if="items.length === 0" state="empty" :body="t('notifications.empty')" />
        <ul v-else class="framed">
          <NoticeRow
            v-for="item in items"
            :key="item.id"
            :item="item"
            :busy="busyWith(item)"
            :refusals="refusedOn(item)"
            @open="open(item, $event)"
            @take-on="takeOn(item)"
          />
        </ul>
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="page = $event" @per-page="resize" />
      </ResourceState>
    </template>

    <ResourceState v-else :resource="rules" :rows="8">
      <PageSection :title="t('notifications.rules')" :subtitle="t('notifications.rulesHint')">
        <ul class="framed">
          <AlertRule v-for="entry in offered" :key="entry.type" :entry="entry" :ways="ways" @saved="rules.load()" />
        </ul>
      </PageSection>
      <PageSection v-if="alwaysOn.length > 0" :title="t('notifications.alwaysOn')" :subtitle="t('notifications.alwaysOnWhy')">
        <dl class="framed always">
          <div v-for="entry in alwaysOn" :key="entry.type">
            <dt>{{ inLanguage(entry, 'name', locale) }}</dt>
            <dd>{{ inLanguage(entry, 'description', locale) }}</dd>
          </div>
        </dl>
      </PageSection>
      <WaysToArrive :ways="ways" :quiet-hours="rules.data.value.meta.default_quiet_hours" />
    </ResourceState>
  </PageBody>
</template>

<style scoped>
.framed { margin: 0; padding: 0; overflow: hidden; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.always { font-size: var(--type-1); line-height: var(--leading-body); }
.always > div { padding: var(--space-3) var(--space-5); }
.always > div + div { border-block-start: 1px solid var(--border); }
.always dd { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 720px) { .always > div { padding: var(--space-3) var(--space-4); } }
</style>
