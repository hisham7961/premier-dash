<script setup>
/*
 * A view none of whose figures is known: what it would tell, each by its name with an empty place for its figure, why there is none, said
 * once, and beside it the step that would make it known.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import Gripping from '../../layout/Gripping.vue';
import OpeningNeeds from './OpeningNeeds.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({ opening: { type: Object, required: true }, /** The page said already that nothing is connected, and how to: what it would tell then stands under that by its names. */ quiet: Boolean });
const { t, locale } = useI18n();
const { read } = useTiles();
const opens = useOpenable();
const router = useRouter();
const CONNECT = '/enterprise/integrations/catalogue';
const tiles = computed(() => props.opening.figures.tiles.map(read));
const beside = computed(() => props.opening.needs ?? props.opening.ways);
const says = computed(() => sentenceOf(props.opening.figures.says, locale.value));
</script>

<template>
  <Gripping :form="beside ? 'step' : 'plain'" :wide="8" :rows="[200, 120]">
    <template #lead="{ grips }">
      <Tile :rank="quiet ? null : 'lead'" :title="sentenceOf(opening.figures.title, locale)" :wide="12" :grips="grips">
        <p v-if="!quiet" class="none-yet big">{{ t('enterprise.ground.noneYet') }}</p>
        <WhyMissing v-if="!quiet" class="none-yet__why" :figures="tiles.map(({ label, value }) => ({ label, metric: value }))" />
        <p v-if="says" class="none-yet__says">{{ isolateFigures(says) }}</p>
        <ul class="none-yet__all">
          <li v-for="one in tiles" :key="one.key"><span>{{ one.label }}</span><span class="sr-only">{{ ' ' }}{{ t('metric.unavailable') }}</span><i aria-hidden="true" /><small v-if="one.note">{{ isolateFigures(one.note) }}</small></li>
        </ul>
        <!-- Nothing here leads to what would make it known: then the way to connect a system does. -->
        <UiButton v-if="!quiet && !beside && opens(CONNECT)" class="none-yet__act" size="sm" variant="primary" @click="router.push(CONNECT)">{{ t('enterprise.center.pages.catalogue') }}</UiButton>
      </Tile>
    </template>
    <template v-if="beside" #beside="{ grips }"><OpeningNeeds :block="beside" :grips="grips" class="none-yet__beside" /></template>
  </Gripping>
</template>

<style scoped>
.none-yet { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); }
.none-yet__why { margin-block-start: var(--space-2); }
.none-yet__says { max-inline-size: 60ch; margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.none-yet__act { align-self: flex-start; margin-block-start: var(--space-4); }
.none-yet__all { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-4) var(--space-2); margin: auto 0 0; padding: var(--space-5) 0 0; list-style: none; }
.none-yet__all li { display: flex; flex-direction: column; gap: var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.none-yet__all i { order: -1; display: block; block-size: 72px; border: 1px solid var(--line); border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--ring-rest) 0 1.5px, transparent 1.5px 7px); }
.none-yet__all small { color: var(--text-3); font-size: var(--type-0); }
@media (max-width: 640px) { .none-yet__all { grid-template-columns: repeat(2, minmax(0, 1fr)); } .none-yet__all i { block-size: 48px; } }
</style>
