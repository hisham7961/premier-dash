<script setup>
/*
 * The frame of a centre: its navigation, and the page being read beside it.
 *
 * Every address of a centre is a child of its frame, so moving between two of them changes the page
 * and leaves the navigation where it was. A page opens once the company its address names is among
 * those on show, so none of them asks about a record that the companies at the top would hide.
 *
 * What stands in place of the page, because the centre or a part of it is off, is given in `instead`.
 */
import PageBody from '../PageBody.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** From `useNamedEntity()`: `here`, `looking` or `outOfReach`. */
    state: { type: String, required: true },
});
defineEmits(['forget']);

const { t } = useI18n();
</script>

<template>
  <div class="center">
    <slot name="nav" />
    <div class="center__page">
      <slot name="bar" />
      <slot name="instead">
        <router-view v-if="state === 'here'" v-slot="{ Component, route: current }">
          <Transition name="fade" mode="out-in">
            <component :is="Component" :key="current.path" />
          </Transition>
        </router-view>
        <PageBody v-else-if="state === 'looking'"><StateBlock state="loading" :rows="6" /></PageBody>
        <PageBody v-else>
          <StateBlock state="forbidden" page :title="t('legal.frame.outOfReach')" :body="t('legal.frame.outOfReachBody')">
            <UiButton size="sm" @click="$emit('forget')">{{ t('legal.frame.ownCompanies') }}</UiButton>
          </StateBlock>
        </PageBody>
      </slot>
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
/* The navigation of a page that needs the width stands over it. */
@media (min-width: 1280px) and (max-width: 1759px) {
    .center:has(> .cnav--yields) { display: block; }
}
</style>
