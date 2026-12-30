<script setup>
/*
 * A page about one group of companies: the way back to the list, the title, the pages beside it and
 * the content. A record of the group says whose it is and has no tabs of its own.
 *
 * What the reader's own keys or companies do not reach is not offered as a tab: a page that could
 * only refuse is no page.
 */
import { computed } from 'vue';
import AlertBanner from '../AlertBanner.vue';
import LegalTrail from '../legal/LegalTrail.vue';
import ModuleTabs from '../legal/ModuleTabs.vue';
import PageBody from '../PageBody.vue';
import PageHeader from '../PageHeader.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The record's own title. A page of the group itself has the group's name. */
    title: { type: String, default: null },
    /** What is told of the record: its kind and its days. */
    subtitle: { type: String, default: null },
    /** What a page of the group is there for. */
    purpose: { type: String, default: null },
});

const { t, locale } = useI18n();
const { group, may } = useGroup();

const name = computed(() => asWritten(inLocale(group.value, 'name', locale.value)));
const tabs = computed(() => {
    const at = `/finance/consolidation/${group.value.id}`;
    const { holds_all: holdsAll } = group.value;
    const figures = Boolean(may.value.see_figures);

    return [
        { key: 'overview', to: at },
        { key: 'reports', to: `${at}/reports` },
        ...(figures ? [{ key: 'matches', to: `${at}/matches` }] : []),
        ...(holdsAll && figures ? [{ key: 'entries', to: `${at}/entries` }] : []),
        ...(holdsAll ? ['structures', 'policies', 'charts'].map((key) => ({ key, to: `${at}/${key}` })) : []),
    ].map(({ key, to }) => ({ to, label: t(`consolidation.tabs.${key}`) }));
});
</script>

<template>
  <PageBody>
    <PageHeader :title="props.title ?? name" :subtitle="subtitle" :purpose="purpose" :show-scope="false">
      <template #way><LegalTrail :whose="props.title === null ? null : name" /></template>
      <template #actions><slot name="actions" /></template>
    </PageHeader>
    <ModuleTabs v-if="props.title === null" :tabs="tabs" :label="name" />
    <AlertBanner v-if="group.archived_at" tone="info" :title="t('consolidation.putAway')" :body="t('consolidation.putAwayBody')" />
    <slot />
  </PageBody>
</template>
