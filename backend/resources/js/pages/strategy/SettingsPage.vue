<script setup>
/*
 * Where the strategic center works and who may do what in it: the switch for all of it and for each
 * company, the permissions in the words they are given in, and the way to what is set elsewhere.
 *
 * It is read while the center is off, because here is where it is turned on.
 */
import { computed } from 'vue';
import CenterSwitch from '../../components/center/CenterSwitch.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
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

const LINKS = { users: '/admin/users', companies: '/admin/companies', budget: '/strategy/budget', sources: '/strategy/sources', ai: '/admin/ai', legal: '/legal' };
const links = computed(() => Object.entries(LINKS).filter(([, to]) => opens(to) !== null));
</script>

<template>
  <StrategyPage :title="t('strategy.web.settings.title')" :subtitle="t('strategy.web.settings.subtitle')">
    <ResourceState :resource="center">
      <CenterSwitch :now="now" :turn="turn" :reread="reread" />
    </ResourceState>

    <PageSection :title="t('strategy.web.settings.permissions')" :subtitle="t('strategy.web.settings.permissionsNote')">
      <ResourceState :resource="rights">
        <dl class="rights">
          <div v-for="one in permissions" :key="one.key" class="rights__one">
            <dt>{{ one.name }}<StatusChip v-if="one.isSensitive" tone="warning" :label="t('strategy.web.settings.sensitive')" /></dt>
            <dd>{{ one.does }}</dd>
          </div>
        </dl>
      </ResourceState>
    </PageSection>

    <PageSection v-if="links.length > 0" :title="t('strategy.web.settings.elsewhere')">
      <ul class="links"><li v-for="[key, to] in links" :key="key"><OpenableLink :to="to">{{ t(`strategy.web.settings.links.${key}`) }}</OpenableLink></li></ul>
    </PageSection>
  </StrategyPage>
</template>

<style scoped>
.rights { margin: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 0 32px; }
.rights__one { padding: 12px 0; border-block-start: 1px solid var(--border); }
.rights dt { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; color: var(--text); font-size: 14.5px; font-weight: 600; }
.rights dd { margin: 4px 0 0; color: var(--text-muted); font-size: 13.5px; line-height: 1.6; }
.links { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 4px 24px; }
.links a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
