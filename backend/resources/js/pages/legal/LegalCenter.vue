<script setup>
/*
 * The Legal & Compliance Center: its navigation, and the page being read beside it — V4 §3.
 *
 * Every `/legal` route is a child of this one, so moving between two of them changes the page and
 * leaves the navigation where it was. Each child states its own permission; this states none,
 * because the tax settings ask for administration access and not for `legal.view`.
 */
import LegalNav from '../../components/legal/LegalNav.vue';
</script>

<template>
  <div class="center">
    <LegalNav />
    <div class="center__page">
      <router-view v-slot="{ Component, route: current }">
        <Transition name="fade" mode="out-in">
          <component :is="Component" :key="current.path" />
        </Transition>
      </router-view>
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
