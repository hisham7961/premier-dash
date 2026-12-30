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
import InBar from '../../components/frame/InBar.vue';
import OfficeBar from '../../components/workforce/OfficeBar.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import WorkforceNav from '../../components/workforce/WorkforceNav.vue';
import { workforce as api } from '../../api/workforce.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useWorkforceAddress } from '../../composables/useWorkforceView.js';
import { tellBy } from '../../lib/format.js';
import { whyClosed } from '../../lib/refusals.js';
import { EVERY_PAGE, wayIntoWorkforce } from '../../lib/workforce/center.js';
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
/** A record says under its name what it is; what a list is there for stands behind a mark of its own in the bar. */
const isRecord = computed(() => page.value?.to?.includes(':') === true);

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
/** The address of the center itself leads on to its first page that is this reader's, which is one of the office. */
const way = wayIntoWorkforce(useOpenable());
const leadsOn = way !== null;
/** The page the address of the center leads on to. */
const first = EVERY_PAGE.find(({ to }) => to === way) ?? null;
/** Whether the choice of the office, or whom the page is shown for, will stand over it once the offices are known. */
const willHaveARow = computed(() => (leadsOn && page.value === null) || (closed.value === 'loading' && (of.value === 'office' || (page.value?.takes?.length ?? 0) > 0)));
const isHeld = computed(() => of.value === 'office' && closed.value === null && ['paused', 'stopped'].includes(store.office.state));

/** Another office is another page. What stood in the first is taken away whole, and nothing of it fades out under the name of the next. */
const whose = computed(() => (of.value === 'office' ? keyOf(store.office) : of.value));
</script>

<template>
  <CenterFrame state="here">
    <template #nav><WorkforceNav :ask="ask" :waits="closed === 'loading'" /></template>
    <template #bar>
      <OfficeBar v-if="willHaveARow || hasBar" :page="page ?? first" :coming="willHaveARow" />
      <InBar v-if="willHaveARow && page !== null && !isRecord" place="purpose" coming />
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
