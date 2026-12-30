<script setup>
/* An office nobody works in yet: what the page tells comes with the first employee, who is taken in from here by whoever may. */
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** As `NothingYet` takes them: the outline of the page, and whether it opens the page over what else stands there. */
    shape: { type: String, default: null },
    leads: { type: Boolean, default: false },
});

const { t } = useI18n();
</script>

<template>
  <NothingYet :text="t('workforce.office.nobodyYet')" :shape="shape" :leads="leads"><OpenableLink to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></NothingYet>
</template>
