<script setup>
/* A day, a week, a month and a quarter that would fit who is at work here, folded where the office has its schedules. Nothing of it is on until somebody takes it. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import UiButton from '../../UiButton.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ResourceState from '../../ResourceState.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { rhythmOf } from '../../../lib/workforce/ops.js';
import { calledBy, comma, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

defineProps({ opening: { type: String, default: null }, open: { type: Boolean, default: false } });
const emit = defineEmits(['take']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.fits.${key}`);
const fits = useWorkforceResource(async (ask) => {
    const { data, meta } = await ask('/schedules/fits');

    return data.map((one) => ({ ...one, zone: meta.zone }));
});
/** Those that can be taken, those that stand already, and the others under the reason they share. */
const free = computed(() => (fits.data.value ?? []).filter((one) => !one.why_not && !one.stands));
const set = computed(() => (fits.data.value ?? []).filter((one) => one.stands));
const closed = computed(() => [...Map.groupBy((fits.data.value ?? []).filter((one) => one.why_not && !one.stands), (one) => saidIn(one.why_not, locale.value))].map(([why, some]) => ({ why, names: formatList(some.map((one) => saidIn(one.names, locale.value)), locale.value) })));
defineExpose({ load: () => fits.load() });
</script>

<template>
  <FoldedPart v-if="fits.data.value?.length !== 0" :label="word('title')" :says="word('says')" :open="open || fits.blocked.value || null">
    <ResourceState :resource="fits" :rows="3">
      <ul v-if="free.length > 0" class="fits">
        <li v-for="one in free" :key="one.key" class="fits__one">
          <b class="num">{{ one.at }}</b>
          <div>
            <p class="fits__name"><bdi>{{ saidIn(one.names, locale) }}</bdi></p>
            <p class="fits__says">{{ isolateFigures(rhythmOf(one, t, locale)) }}</p>
          </div>
          <UiButton v-if="!one.why_not" size="sm" :aria-label="calledBy(word('take'), saidIn(one.names, locale))" :loading="opening === one.key" @click="emit('take', one)">{{ word('take') }}</UiButton>
        </li>
      </ul>
      <p v-if="set.length > 0" class="fits__closed"><b>{{ word('stands') }}</b> <template v-for="(one, n) in set" :key="one.key"><template v-if="n > 0">{{ comma(locale) }}</template><OpenableName :to="`/workforce/schedules/${one.stands}`"><bdi>{{ saidIn(one.names, locale) }}</bdi></OpenableName></template></p>
      <p v-for="one in closed" :key="one.why" class="fits__closed"><b>{{ one.why }}</b> {{ one.names }}</p>
    </ResourceState>
  </FoldedPart>
</template>

<style scoped>
.fits__closed { max-inline-size: 72ch; margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.fits__closed b { display: block; font-weight: var(--weight-name); color: var(--text); }
.fits { display: grid; gap: 0 var(--space-7); margin: 0; padding: 0; list-style: none; }
.fits__one { display: grid; grid-template-columns: 64px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-3); padding: var(--space-3) 0; }
.fits__one > b { align-self: start; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.fits__one p { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.fits__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.fits__says { font-size: var(--type-1); color: var(--text-3); }
@media (min-width: 1180px) { .fits { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 480px) { .fits__one { grid-template-columns: 56px minmax(0, 1fr); } .fits__one > :last-child { grid-column: 2; justify-self: start; } }
</style>
