<script setup>
/*
 * The Enterprise Connectivity and Operational Intelligence Center: its navigation, what is in view, and the page being read.
 *
 * What a page is about and what it can be narrowed to stands in its list, so the choices are drawn here once and a page
 * draws none of its own. A page opens only for companies that are open to its reader and for which the center is on.
 * Otherwise this says which of the two it is, and what can be done.
 */
import { computed, onScopeDispose } from 'vue';
import CenterFrame from '../../components/center/CenterFrame.vue';
import ClosedCenter from '../../components/center/ClosedCenter.vue';
import EnterpriseNav from '../../components/enterprise/EnterpriseNav.vue';
import InBar from '../../components/frame/InBar.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import WaitingOpening from '../../components/enterprise/opening/WaitingOpening.vue';
import ViewBar from '../../components/center/ViewBar.vue';
import { useEnterpriseAddress } from '../../composables/useEnterpriseView.js';
import { whyClosed } from '../../lib/refusals.js';
import { useEnterpriseStore } from '../../stores/enterprise.js';
import { useI18n } from '../../i18n/index.js';

const store = useEnterpriseStore();
const { locale } = useI18n();
const { page, forget } = useEnterpriseAddress();

store.enter();
onScopeDispose(store.leave);

/** What this center says otherwise than every other while a page of it is closed. */
const OWN = Object.fromEntries(['offTitle', 'offBody', 'notPermittedTitle', 'notPermittedBody'].map((key) => [`closed.${key}`, `enterprise.base.closed.${key}`]));

const isAboutCompanies = computed(() => page.value !== null && page.value.of !== 'center');
/** A record says under its name what it is; what a list is there for stands behind a mark of its own in the bar. */
const isRecord = computed(() => page.value?.to?.includes(':') === true);

/** Why nothing stands here, or null where the page does. */
const closed = computed(() => {
    if (!isAboutCompanies.value) return null;
    if (store.state !== 'ready') return ['idle', 'loading'].includes(store.state) ? 'loading' : store.state;
    if (!store.isOn) return 'off';
    if (store.companies.length === 0) return 'none';
    if (store.refused !== null) return null;
    if (page.value.of !== 'company' && store.group !== null) return null;
    if (store.company.closed !== null) return store.company.closed === 'not_permitted' ? 'notPermitted' : 'part';

    return store.company.is_on ? null : 'offForOne';
});

/** The server says who may turn all of it, and who a company. */
const mayTurn = computed(() => (closed.value === 'off' ? store.told?.data : store.company)?.may?.includes('turn') ?? false);
</script>

<template>
  <CenterFrame :state="isAboutCompanies && store.refused !== null ? 'outOfReach' : 'here'" @forget="forget">
    <template #nav><EnterpriseNav /></template>
    <template v-if="closed === 'loading' || (isAboutCompanies && store.state === 'ready' && store.isOn && store.companies.length > 0)" #bar>
      <template v-if="closed === 'loading'"><InBar place="scope" coming /><InBar v-if="!isRecord && page.group !== 'areas'" place="purpose" coming /></template>
      <ViewBar v-else :page="page" :store="store" />
    </template>
    <template v-if="closed" #instead>
      <PageBody>
        <!-- What comes is waited for in its own shape, before and after it is known whose it is. -->
        <WaitingOpening v-if="closed === 'loading'" :state="page.group === 'areas'" />
        <StateBlock
          v-else-if="['error', 'offline', 'forbidden'].includes(closed)"
          :state="closed" page :body="closed === 'forbidden' ? whyClosed(store.error, locale) : null"
          @retry="store.reload()"
        />
        <ClosedCenter v-else :why="closed" :store="store" settings="/enterprise/settings" :turns="mayTurn" :own="OWN" />
      </PageBody>
    </template>
  </CenterFrame>
</template>
