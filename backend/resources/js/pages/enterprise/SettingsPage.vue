<script setup>
/*
 * Where the connectivity center works: its switch and that of each company, and what is set for each of them. It is read
 * while the center is off.
 *
 * The switch leads, and what is set on pages of its own stands under it with what each is for. What is set outside of the center stands
 * in the row of the head and not here a second time.
 */
import { computed } from 'vue';
import CenterSwitch from '../../components/center/CenterSwitch.vue';
import EnterprisePage from '../../components/enterprise/EnterprisePage.vue';
import RowList from '../../components/legal/RowList.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import WaitingOpening from '../../components/enterprise/opening/WaitingOpening.vue';
import { enterprise } from '../../api/enterprise.js';
import { pagesWithin } from '../../lib/enterprise/center.js';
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
</script>

<template>
  <EnterprisePage :title="t('enterprise.base.pages.settings')" :subtitle="t('enterprise.base.settings.subtitle')">
    <WaitingOpening v-if="now === null && ['idle', 'loading'].includes(center.state.value)" pair />
    <ResourceState v-else :resource="center">
      <CenterSwitch :now="switches" :turn="turn" :reread="reread" :own="OWN" />
    </ResourceState>
    <Tile v-if="own.length > 0" class="own" :title="t('enterprise.center.settings.title')"><RowList :rows="own" bare /></Tile>
  </EnterprisePage>
</template>

<style scoped>
/* Two or three of them stand beside each other where there is room, each whole. */
@media (min-width: 900px) { .own :deep(ul) { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); column-gap: var(--space-5); } }
</style>
