<script setup>
/* A day, a week, a month and a quarter that would fit who is at work here. Nothing of it is on until somebody takes it. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { rhythmOf } from '../../../lib/workforce/ops.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

defineProps({ opening: { type: String, default: null } });
const emit = defineEmits(['take']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.fits.${key}`);
const fits = useWorkforceResource(async (ask) => {
    const { data, meta } = await ask('/schedules/fits');

    return data.map((one) => ({ ...one, zone: meta.zone }));
});
/** Those that can be taken or stand already, and the others under the reason they share. */
const open = computed(() => (fits.data.value ?? []).filter((one) => !one.why_not || one.stands));
const closed = computed(() => [...Map.groupBy((fits.data.value ?? []).filter((one) => one.why_not && !one.stands), (one) => saidIn(one.why_not, locale.value))].map(([why, some]) => ({ why, names: formatList(some.map((one) => saidIn(one.names, locale.value)), locale.value) })));
defineExpose({ load: () => fits.load() });
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('says')" :resource="fits" :is-empty="(all) => all.length === 0">
    <ul v-if="open.length > 0" class="fits">
      <li v-for="one in open" :key="one.key" class="fits__one">
        <div>
          <p class="fits__name"><OpenableName :to="one.stands ? `/workforce/schedules/${one.stands}` : null"><bdi>{{ saidIn(one.names, locale) }}</bdi></OpenableName></p>
          <p class="fits__says">{{ isolateFigures(rhythmOf(one, t, locale)) }}</p>
        </div>
        <span v-if="one.stands" class="fits__stands">{{ word('stands') }}</span>
        <UiButton v-else-if="!one.why_not" size="sm" :loading="opening === one.key" @click="emit('take', one)">{{ word('take') }}</UiButton>
      </li>
    </ul>
    <p v-for="one in closed" :key="one.why" class="fits__closed"><b>{{ one.why }}</b> {{ one.names }}</p>
  </WorkforceRegion>
</template>

<style scoped>
.fits__closed { max-inline-size: 72ch; margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.fits__closed b { display: block; font-weight: var(--weight-name); color: var(--text); }
.fits { margin: 0; padding: 0; list-style: none; }
.fits__one { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; }
.fits__one > div { flex: 1 1 280px; min-width: 0; }
.fits__one p { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.fits__name { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.fits__says, .fits__stands { font-size: var(--type-1); color: var(--text-muted); }
</style>
