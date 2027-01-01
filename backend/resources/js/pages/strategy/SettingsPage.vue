<script setup>
/*
 * Where the strategic center works and who may do what in it: the switch for all of it and for each
 * company, the permissions in the words they are given in, and the way to what is set elsewhere.
 *
 * It is read while the center is off, because here is where it is turned on.
 */
import { computed } from 'vue';
import CenterSwitch from '../../components/center/CenterSwitch.vue';
import CenterRegion from '../../components/strategy/CenterRegion.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import StrategyPage from '../../components/strategy/StrategyPage.vue';
import { strategy } from '../../api/strategy.js';
import { inLocale } from '../../lib/bilingual.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useStrategyResource } from '../../composables/useStrategyView.js';
import { useStrategyStore } from '../../stores/strategy.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const store = useStrategyStore();
const opens = useOpenable();

const center = useStrategyResource((ask) => ask('/switch'));
const rights = useStrategyResource((ask) => ask('/settings'));

const now = computed(() => center.data.value?.data ?? null);
const turn = (company, body) => (company === null ? strategy.turnCenter(body) : strategy.turnCompany(company.id, body));
const reread = () => Promise.all([center.load(), store.reload()]);

const permissions = computed(() => (rights.data.value?.data?.permissions ?? []).map((one) => ({
    key: one.key, name: inLocale(one, 'name', locale.value), does: inLocale(one, 'does', locale.value), isSensitive: one.is_sensitive,
})));

/** Those that can do harm stand under one heading of their own, and not with a mark on each. */
const groups = computed(() => [
    { key: 'sensitive', name: t('strategy.web.settings.sensitive'), rights: permissions.value.filter(({ isSensitive }) => isSensitive) },
    { key: 'others', name: null, rights: permissions.value.filter(({ isSensitive }) => !isSensitive) },
].filter(({ rights }) => rights.length > 0).reverse());

const LINKS = { users: '/admin/users', companies: '/admin/companies', budget: '/strategy/budget', sources: '/strategy/sources', ai: '/admin/ai', legal: '/legal' };
const links = computed(() => Object.entries(LINKS).filter(([, to]) => opens(to) !== null));
</script>

<template>
  <StrategyPage :title="t('strategy.web.settings.title')" :subtitle="t('strategy.web.settings.subtitle')">
    <ResourceState :resource="center">
      <CenterSwitch :now="now" :turn="turn" :reread="reread" />
    </ResourceState>

    <!-- Looked up when a role is made, and else in nobody's way. -->
    <CenterRegion v-if="['error', 'offline', 'forbidden'].includes(rights.state.value)" :title="t('strategy.web.settings.permissions')" :subtitle="t('strategy.web.settings.permissionsNote')" :resource="rights" />
    <ResourceState v-else :resource="rights" :rows="1">
      <FoldedPart :label="t('strategy.web.settings.permissions')" :says="t('strategy.web.settings.permissionsNote')">
        <template v-for="group in groups" :key="group.key">
          <h3 v-if="group.name" class="rights__of">{{ group.name }}</h3>
          <dl class="rights">
            <div v-for="one in group.rights" :key="one.key" class="rights__one"><dt>{{ one.name }}</dt><dd>{{ one.does }}</dd></div>
          </dl>
        </template>
      </FoldedPart>
    </ResourceState>

    <CenterRegion v-if="links.length > 0" :title="t('strategy.web.settings.elsewhere')">
      <ul class="links"><li v-for="[key, to] in links" :key="key"><OpenableLink :to="to">{{ t(`strategy.web.settings.links.${key}`) }}</OpenableLink></li></ul>
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.rights { margin: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-6); }
.rights__of { margin: var(--space-6) 0 var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.rights dt { color: var(--text); font-size: var(--type-2); font-weight: 500; }
.rights dd { margin: var(--space-1) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.links { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-2); }
.links a { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--up); color: var(--text); font-size: var(--type-1); font-weight: 500; text-decoration: none; }
.links a:hover { background: var(--control-lit); }
</style>
