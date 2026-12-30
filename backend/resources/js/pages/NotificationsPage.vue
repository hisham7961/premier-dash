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
import { RouterLink, useRouter } from 'vue-router';
import AlertRule from '../components/notices/AlertRule.vue';
import DaysAndHours from '../components/notices/DaysAndHours.vue';
import Gripping from '../components/layout/Gripping.vue';
import NoticeRow from '../components/notices/NoticeRow.vue';
import FigureText from '../components/ui/FigureText.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import ResourceState from '../components/ResourceState.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import Sheet from '../components/layout/Sheet.vue';
import StateBlock from '../components/StateBlock.vue';
import Tile from '../components/layout/Tile.vue';
import TablePager from '../components/TablePager.vue';
import UiButton from '../components/UiButton.vue';
import WaitingAlerts from '../components/notices/WaitingAlerts.vue';
import WaysToArrive from '../components/notices/WaysToArrive.vue';
import { isolateFigures } from '../components/figureText.js';
import { notifications as api } from '../api/endpoints.js';
import { NOTICE_TONES, daysOf, inLanguage, pageOf, saysTheSame, sidesOf } from '../lib/notices.js';
import { formatDateTime, formatNumber } from '../lib/format.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { useNotices } from '../composables/useNotices.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();

const tab = ref('inbox');

/* ── What this person was told ─────────────────────────────────────────────────────────── */

const page = ref(1);
const perPage = ref(25);
const only = ref('all');
const feed = useResource(() => api.index({ page: page.value, per_page: perPage.value, ...(only.value === 'unread' ? { unread_only: 1 } : {}) }));
const items = computed(() => feed.data.value?.data ?? []);
const days = computed(() => daysOf(items.value, { t, locale: locale.value }));
/** As many days as one takes in at a glance; the list holds them all. */
const MOST_DAYS = 7;
const meta = computed(() => feed.data.value?.meta ?? null);
const waiting = computed(() => meta.value?.waiting ?? []);
/** Every one of them, not only those on this page. */
const unread = computed(() => meta.value?.unread ?? null);
const lenses = computed(() => [
    { value: 'all', label: t('notifications.all') },
    { value: 'unread', label: t('notifications.isUnread') },
]);
const drawnDays = computed(() => days.value.slice(0, MOST_DAYS));
/** What is drawn is this page of them and never all: it says how many of how many. */
const drawnSays = computed(() => {
    const n = drawnDays.value.reduce((sum, day) => sum + day.items.length, 0);
    const of = { n: formatNumber(n, { locale: locale.value }), total: formatNumber(meta.value?.total ?? n, { locale: locale.value }) };

    return n < (meta.value?.total ?? n) ? t(page.value === 1 ? 'notifications.latestOf' : 'notifications.someOf', of) : null;
});
/** Of those on this page that nobody has read, the one that weighs most, and of equals the latest. */
const GRAVE = ['danger', 'warning'];
const gravest = computed(() => items.value.filter((item) => !item.read_at && GRAVE.includes(item.severity)).sort((a, b) => GRAVE.indexOf(a.severity) - GRAVE.indexOf(b.severity))[0] ?? null);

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
        <UiButton v-if="!auth.isFromOutside" :icon="tab === 'inbox' ? 'sliders' : 'notifications'" @click="tab = tab === 'inbox' ? 'rules' : 'inbox'">{{ t(tab === 'inbox' ? 'notifications.rules' : 'notifications.toNotices') }}</UiButton>
      </template>
    </PageHeader>

    <ResourceState v-if="tab === 'inbox'" :resource="feed" :rows="6">
      <Gripping v-if="days.length > 0" form="step" :wide="8" beside-first>
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('notifications.cameWhen')" :wide="12" :grips="grips"><DaysAndHours :days="drawnDays" :says="drawnSays" /></Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :hue="unread > 0 ? 'lime' : 'teal'" :title="t('notifications.isUnread')" :wide="12" :grips="grips">
            <div class="unread">
              <p class="unread__many"><FigureText v-if="unread !== null" :value="unread" kind="count" /></p>
              <UiButton v-if="unread > 0" variant="primary" size="lg" icon="check" @click="markAllRead">{{ t('notifications.markAllRead') }}</UiButton>
            </div>
          </Tile>
        </template>
        <Tile v-if="gravest" :hue="NOTICE_TONES[gravest.severity] === 'danger' ? 'coral' : 'graphite'" :title="t('notifications.gravest')" :wide="12">
          <div class="gravest">
            <p class="gravest__title">
              <RouterLink v-if="opens(pageOf(gravest, router))" :to="pageOf(gravest, router)" @click="open(gravest, $event)"><bdi>{{ inLanguage(gravest, 'title', locale) }}</bdi></RouterLink>
              <bdi v-else>{{ inLanguage(gravest, 'title', locale) }}</bdi>
            </p>
            <p v-if="inLanguage(gravest, 'body', locale)" class="gravest__about">{{ isolateFigures(inLanguage(gravest, 'body', locale)) }}</p>
            <p class="gravest__when"><bdi>{{ formatDateTime(gravest.created_at, locale) }}</bdi></p>
          </div>
        </Tile>
      </Gripping>
      <Sheet :title="t('notifications.title')">
        <template #acts><SegmentedTabs :model-value="only" :options="lenses" :aria-label="t('notifications.title')" @update:model-value="narrow" /></template>
        <WaitingAlerts v-if="waiting.length > 0" :waiting="waiting" />
        <StateBlock v-if="items.length === 0" state="empty" :title="only === 'unread' ? t('notifications.empty') : null" :body="only === 'unread' ? '' : t('notifications.comesHere')" />
        <section v-for="day in days" :key="day.key" class="day" :aria-label="day.name">
          <h3 class="day__name"><bdi>{{ day.name }}</bdi></h3>
          <ul class="day__rows">
            <NoticeRow
              v-for="(item, i) in day.items"
              :key="item.id"
              :item="item"
              :follows="saysTheSame(item, day.items[i - 1])"
              :busy="busyWith(item)"
              :refusals="refusedOn(item)"
              @open="open(item, $event)"
              @take-on="takeOn(item)"
            />
          </ul>
        </section>
        <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" @page="page = $event" @per-page="resize" /></template>
      </Sheet>
    </ResourceState>

    <ResourceState v-else :resource="rules" :rows="8">
      <!-- What was switched off stands beside the ways: both are what this person will not hear of. -->
      <Gripping form="step" :wide="9" :reach="140" :rows="[150, 80]">
        <template #lead="{ grips }"><WaysToArrive :ways="ways" :quiet-hours="rules.data.value.meta.default_quiet_hours" :grips="grips" /></template>
        <template #beside="{ grips }">
          <Tile :hue="off.length > 0 ? 'amber' : 'teal'" :title="t('notifications.off')" :wide="12" :grips="grips"><p class="unread__many"><FigureText :value="off.length" kind="count" /></p></Tile>
        </template>
        <Tile :title="t('notifications.limits')" :wide="12"><p class="limits">{{ t('notifications.rulesHint') }}</p></Tile>
      </Gripping>

      <Sheet :title="t('notifications.rules')">
        <section v-for="side in sides" :key="side.key" class="side" :aria-label="side.name">
          <h2 class="side__name">{{ side.name }}</h2>
          <ul class="side__rules">
            <AlertRule v-for="entry in side.entries" :key="entry.type" :entry="entry" :ways="ways" @saved="rules.load()" />
          </ul>
        </section>
      </Sheet>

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
.unread { display: grid; align-content: space-between; justify-items: start; gap: var(--space-5); block-size: 100%; }
.unread__many { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.limits { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.gravest { display: flex; flex-direction: column; align-items: start; gap: var(--space-2); block-size: 100%; }
.gravest p { margin: 0; }
.gravest__title { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.gravest__about { margin-block-end: auto; font-size: var(--type-2); line-height: var(--leading-body); }
.gravest__when { color: var(--text-2); font-size: var(--type-1); }
.gravest__title a { color: inherit; text-decoration-color: color-mix(in srgb, currentColor 40%, transparent); text-underline-offset: 4px; }
/* The day at one side and its notices at the other, so that the eye goes down the days and stops at one. */
.day { display: grid; grid-template-columns: 9rem minmax(0, 1fr); gap: 0 var(--space-4); padding: var(--space-3) var(--table-inset); }
.day:first-of-type { padding-block-start: var(--space-5); }
.day:last-of-type { padding-block-end: var(--space-5); }
.day__name { position: sticky; inset-block-start: 88px; align-self: start; margin: 0; padding-block: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.day__rows { display: grid; gap: var(--space-2); min-width: 0; margin: 0; padding: 0; list-style: none; }

.side { display: grid; grid-template-columns: 9rem minmax(0, 1fr); gap: var(--space-3) var(--space-4); padding: var(--space-5) var(--table-inset); }
.side__name { margin: 0; padding-block: var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.side__rules { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5) var(--space-6); min-width: 0; margin: 0; padding: 0; list-style: none; }

.always { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: var(--space-2) var(--table-inset) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.always dt { font-size: var(--type-2); font-weight: var(--weight-name); }
.always dd { margin: 0; color: var(--text-3); }

@media (max-width: 900px) {
    .day, .side { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-4); }
    .day__name, .side__name { position: static; }
}
</style>
