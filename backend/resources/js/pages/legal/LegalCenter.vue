<script setup>
/*
 * The Legal & Compliance Center: its navigation, and the page being read beside it — V4 §3.
 *
 * Every `/legal` route is a child of this one, so moving between two of them changes the page and
 * leaves the navigation where it was. Each child states its own permission; this states none,
 * because the tax settings ask for administration access and not for `legal.view`.
 *
 * A page opens once the entity its address names is among those on show, so none of them asks
 * about a record that the companies at the top would hide.
 */
import LegalNav from '../../components/legal/LegalNav.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import { useI18n } from '../../i18n/index.js';
import { useNamedEntity } from '../../composables/useNamedEntity.js';
import { useNamedPlace } from '../../composables/useLegalScope.js';

const { t } = useI18n();
const { state, forget } = useNamedEntity();
useNamedPlace();
</script>

<template>
  <div class="center">
    <LegalNav />
    <div class="center__page">
      <router-view v-if="state === 'here'" v-slot="{ Component, route: current }">
        <Transition name="fade" mode="out-in">
          <component :is="Component" :key="current.path" />
        </Transition>
      </router-view>
      <PageBody v-else-if="state === 'looking'"><StateBlock state="loading" :rows="6" /></PageBody>
      <PageBody v-else>
        <StateBlock state="forbidden" :title="t('legal.frame.outOfReach')" :body="t('legal.frame.outOfReachBody')">
          <UiButton size="sm" @click="forget">{{ t('legal.frame.ownCompanies') }}</UiButton>
        </StateBlock>
      </PageBody>
    </div>
  </div>
</template>

<style scoped>
@media (min-width: 1280px) {
    .center {
        display: flex;
        min-height: 100%;
    }
    .center__page {
        flex: 1;
        min-width: 0;
    }
}
</style>
