<script setup>
/* The way to where a request of the center is answered (`useApprovalsWay`), as a link or as the one step of a piece. */
import UiButton from '../UiButton.vue';
import { useApprovalsWay } from '../../composables/useApprovalsWay.js';
import { useI18n } from '../../i18n/index.js';

/** `act`: it is the one step of the piece it stands in, and looks like one. */
defineProps({ act: Boolean });
const { t } = useI18n();
const address = useApprovalsWay();
</script>

<template>
  <UiButton v-if="address && act" variant="primary" :to="address">{{ t('legal.shared.openApprovals') }}</UiButton>
  <router-link v-else-if="address" :to="address">{{ t('legal.shared.openApprovals') }}</router-link>
</template>
