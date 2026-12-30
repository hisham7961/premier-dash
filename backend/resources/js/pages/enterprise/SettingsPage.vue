<script setup>
/*
 * Where the connectivity center works: its switch and that of each company, and the way to what is set elsewhere. It is
 * read while the center is off.
 *
 * What is set on pages of its own and what is set elsewhere were two boxes of the same size under the switch, which made
 * three things of equal weight on a page whose one answer is whether the center is on. The switch leads, and what is set on other
 * pages stands under it as names.
 */
import { computed } from 'vue';
import CenterSwitch from '../../components/center/CenterSwitch.vue';
import EnterprisePage from '../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import RowList from '../../components/legal/RowList.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import WaitingOpening from '../../components/enterprise/opening/WaitingOpening.vue';
import { enterprise } from '../../api/enterprise.js';
import { pagesWithin } from '../../lib/enterprise/center.js';
import { LEADS_TO } from '../../lib/enterprise/sitemap.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { useEnterpriseStore } from '../../stores/enterprise.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const store = useEnterpriseStore();
const opens = useOpenable();

const center = useResource((signal) => enterprise.center(signal), { immediate: true });
const now = computed(() => center.data.value?.data ?? null);
const switches = computed(() => ({
    ...now.value, companies: now.value.companies.filter(({ state }) => ['on', 'stopped', 'off'].includes(state)).map((one) => ({ ...one, is_paused: one.state === 'stopped' })),
}));

const OWN = Object.fromEntries(['turnOnBody', 'turnOffBody', 'turnOnForBody', 'turnOffForBody', 'paused', 'companiesNote', 'noCompany'].map((key) => [key, `enterprise.base.settings.${key}`]));
const turn = (company, body) => (company === null ? enterprise.turnCenter(body) : enterprise.turnCompany(company.id, body));
const reread = () => Promise.all([center.load(), store.reload()]);
/** What is set on pages of its own, each with what it is for. */
const own = computed(() => pagesWithin('enterprise.settings').filter(({ to }) => opens(to) !== null).map(({ id, to, name, key }) => ({ key: id, to, name: t(name), about: [t(`enterprise.center.settings.${key}`)] })));
const links = computed(() => LEADS_TO.filter(({ to }) => opens(to) !== null));
</script>

<template>
  <EnterprisePage :title="t('enterprise.base.pages.settings')" :subtitle="t('enterprise.base.settings.subtitle')">
    <WaitingOpening v-if="now === null && ['idle', 'loading'].includes(center.state.value)" pair />
    <ResourceState v-else :resource="center">
      <CenterSwitch :now="switches" :turn="turn" :reread="reread" :own="OWN" />
    </ResourceState>
    <TileGrid v-if="own.length > 0 || links.length > 0">
      <Tile v-if="own.length > 0" :title="t('enterprise.center.settings.title')" :wide="links.length > 0 ? 8 : 12"><RowList :rows="own" bare /></Tile>
      <Tile v-if="links.length > 0" :title="t('enterprise.base.settings.elsewhere')" :wide="own.length > 0 ? 4 : 12">
        <ul class="links"><li v-for="{ to, name } in links" :key="to"><OpenableLink :to="to">{{ t(name) }}</OpenableLink></li></ul>
      </Tile>
    </TileGrid>
  </EnterprisePage>
</template>

<style scoped>
.links { display: grid; margin: 0; padding: 0; list-style: none; }
.links a { display: inline-flex; align-items: center; min-height: 44px; color: var(--text); font-weight: var(--weight-name); text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
