<script setup>
/*
 * The AI Workforce Center: its navigation, which office is in view, and the page being read.
 *
 * What a page is about and what it can be narrowed to stands in its list, so the choices are drawn here
 * once and a page draws none of its own. A page opens only in an office that is open to its reader, and
 * is another page in another office. Where none stands, this says why and what can be done.
 */
import { computed, onScopeDispose, watch } from 'vue';
import { useRoute } from 'vue-router';
import CenterFrame from '../../components/center/CenterFrame.vue';
import ClosedOffice from '../../components/workforce/ClosedOffice.vue';
import HeldNote from '../../components/workforce/HeldNote.vue';
import OfficeBar from '../../components/workforce/OfficeBar.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import WorkforceNav from '../../components/workforce/WorkforceNav.vue';
import { workforce as api } from '../../api/workforce.js';
import { useWorkforceAddress } from '../../composables/useWorkforceView.js';
import { tellBy } from '../../lib/format.js';
import { whyClosed } from '../../lib/refusals.js';
import { keyOf, useWorkforceStore } from '../../stores/workforce.js';
import { useI18n } from '../../i18n/index.js';

const store = useWorkforceStore();
const route = useRoute();
const { locale } = useI18n();
const { page } = useWorkforceAddress();

store.enter();
onScopeDispose(store.leave);

/** One search over the records of the office in view, and over every page by its name. */
const ask = computed(() => {
    const id = store.openId;

    return id === null ? null : (params, signal) => api.search(id, params, signal);
});

const of = computed(() => page.value?.of ?? 'center');

// Every page of an office, and all that is drawn in it, tells time by the clock of that office.
watch(() => (of.value === 'office' ? store.office?.clock?.zone : null), tellBy, { immediate: true, flush: 'sync' });
onScopeDispose(() => tellBy(null));

/** Why nothing stands here, or null where the page does. */
const closed = computed(() => {
    if (of.value === 'center') return null;
    if (store.state !== 'ready') return ['idle', 'loading'].includes(store.state) ? 'loading' : store.state;
    if (!store.isOn) return 'off';
    if (store.offices.length === 0) return 'none';
    if (of.value === 'mine') return null;
    if (store.isRefused) return 'stranger';
    const { id, state, why = null } = store.office;
    if (why === 'part_of_the_books') return 'part';
    if (why !== null && why !== 'off') return 'refused';
    if (id === null || state === 'none') return 'unopened';

    return store.openId === null ? 'offHere' : null;
});

const hasBar = computed(() => of.value !== 'center' && store.state === 'ready' && store.isOn && store.offices.length > 0 && !store.isRefused);
const isHeld = computed(() => of.value === 'office' && closed.value === null && ['paused', 'stopped'].includes(store.office.state));

/** Another office is another page. What stood in the first is taken away whole, and nothing of it fades out under the name of the next. */
const whose = computed(() => (of.value === 'office' ? keyOf(store.office) : of.value));
</script>

<template>
  <CenterFrame state="here" :class="{ drawn: page?.drawn }">
    <template #nav><WorkforceNav :ask="ask" /></template>
    <template #bar>
      <OfficeBar v-if="hasBar" :page="page" />
      <HeldNote v-if="isHeld" :office="store.office" />
    </template>
    <template #instead>
      <PageBody v-if="closed">
        <StateBlock
          v-if="['loading', 'error', 'offline', 'forbidden'].includes(closed)"
          :state="closed" :rows="6" :page="closed !== 'loading'" :body="closed === 'forbidden' ? whyClosed(store.error, locale) : null"
          @retry="store.reload()"
        />
        <ClosedOffice v-else :why="closed" :office="store.office" @forget="store.forgetNamed()" />
      </PageBody>
      <div v-else :key="whose">
        <router-view v-slot="{ Component }">
          <Transition name="fade" mode="out-in"><component :is="Component" :key="route.path" /></Transition>
        </router-view>
      </div>
    </template>
  </CenterFrame>
</template>

<style scoped>
/* A page that is a picture stands on the paper of the picture, with everything over it: warm by day, night blue in the evening. */
.drawn :deep(.center__page) {
    --surface: var(--hq-card);
    --surface-sunken: var(--hq-tint);
    --surface-raised: var(--hq-card);
    --brand-50: var(--hq-tint);
    --brand-ink: var(--hq-teal-ink);
    --brand-600: var(--hq-teal-ink);
    --brand-fill: var(--hq-teal);
    --brand-fill-hover: var(--hq-teal-deep);
    --text-on-brand: var(--hq-on-teal);
    --text: var(--hq-ink);
    --text-muted: var(--hq-muted);
    --border: var(--hq-line);
    --border-strong: var(--hq-edge);
    --border-control: var(--hq-edge);
    color: var(--hq-ink);
    background: var(--hq-paper);
    border-radius: var(--corner-tile);
}
</style>
