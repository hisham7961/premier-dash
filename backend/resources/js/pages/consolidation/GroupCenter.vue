<script setup>
/*
 * The groups of companies and every page about one of them. A page about a group opens once the group
 * is there. A group of which the reader holds no company is answered as one that does not exist.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../../components/PageBody.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import PageComing from '../../components/layout/PageComing.vue';
import { provideGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const route = useRoute();
const { opened } = provideGroup();

const isList = computed(() => route.params.group === undefined);
const isMissing = computed(() => opened.error.value?.status === 404);
</script>

<template>
  <router-view v-if="isList || opened.data.value" v-slot="{ Component, route: current }">
    <Transition name="fade" mode="out-in">
      <component :is="Component" :key="current.path" />
    </Transition>
  </router-view>
  <PageBody v-else>
    <StateBlock v-if="isMissing" state="empty" :title="t('consolidation.noGroup')" :body="t('consolidation.noGroupBody')">
      <router-link to="/finance/consolidation">{{ t('consolidation.toGroups') }}</router-link>
    </StateBlock>
    <ResourceState v-else :resource="opened">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
    </ResourceState>
  </PageBody>
</template>
