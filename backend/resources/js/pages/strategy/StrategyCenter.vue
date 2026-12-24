<script setup>
/*
 * The Strategic Intelligence Center: its navigation, what is in view, and the page being read.
 *
 * What a page is about and what it can be narrowed to stands in its list, so the choices are drawn here
 * once and a page draws none of its own. A page opens only for a company that is open to its reader and
 * for which the center is on. Otherwise this says which of the two it is, and what can be done.
 */
import { computed, onScopeDispose } from 'vue';
import CenterFrame from '../../components/center/CenterFrame.vue';
import CenterNav from '../../components/center/CenterNav.vue';
import ClosedCenter from '../../components/strategy/ClosedCenter.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import ViewBar from '../../components/strategy/ViewBar.vue';
import { strategy as api } from '../../api/strategy.js';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useStrategyAddress } from '../../composables/useStrategyView.js';
import { STRATEGY_CENTER, strategyNavigation } from '../../lib/strategy/center.js';
import { whyClosed } from '../../lib/refusals.js';
import { useStrategyStore } from '../../stores/strategy.js';
import { useRoute } from 'vue-router';
import { useI18n } from '../../i18n/index.js';

const store = useStrategyStore();
const route = useRoute();
const opens = useOpenable();
const { locale } = useI18n();
const { ofStrategy } = useNamedPages();
const { page, forget } = useStrategyAddress();

store.enter();
onScopeDispose(store.leave);

const groups = computed(() => strategyNavigation(opens, route.path));
const isOpenNow = computed(() => store.state === 'ready' && store.company !== null && store.isOpenFor(store.company));
/** One search over the records of the company in view, and over every page by its name. */
const ask = computed(() => (isOpenNow.value ? (params, signal) => api.search(store.company.id, params, signal) : null));

const isAboutCompanies = computed(() => page.value !== null && page.value.of !== 'center');

/** Why nothing stands here, or null where the page does. */
const closed = computed(() => {
    if (!isAboutCompanies.value) return null;
    if (store.state !== 'ready') return ['idle', 'loading'].includes(store.state) ? 'loading' : store.state;
    if (!store.isOn) return 'off';
    if (store.companies.length === 0) return 'none';
    if (store.refused !== null) return null;
    if (page.value.of !== 'company' && store.group !== null) return null;
    if (page.value.of === 'group') return 'choose';
    if (store.company.closed !== null) return 'part';

    return store.company.is_on ? null : 'offForOne';
});
</script>

<template>
  <CenterFrame :state="isAboutCompanies && store.refused !== null ? 'outOfReach' : 'here'" @forget="forget">
    <template #nav><CenterNav :center="STRATEGY_CENTER" :groups="groups" :ask="ask" :named="ofStrategy" even-one /></template>
    <template v-if="isAboutCompanies && store.state === 'ready' && store.isOn && store.companies.length > 0" #bar><ViewBar :page="page" /></template>
    <template v-if="closed" #instead>
      <PageBody>
        <StateBlock
          v-if="['loading', 'error', 'offline', 'forbidden'].includes(closed)"
          :state="closed" :rows="6" :page="closed !== 'loading'" :body="closed === 'forbidden' ? whyClosed(store.error, locale) : null"
          @retry="store.reload()"
        />
        <ClosedCenter v-else :why="closed" :company="store.company" />
      </PageBody>
    </template>
  </CenterFrame>
</template>
