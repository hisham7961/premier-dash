<script setup>
/*
 * Somebody from near, as they stand in the office, while their look is chosen. The figure is loaded for this alone; where
 * it cannot be drawn the portrait stands there, and the choice beside it is the same.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiButton from '../../UiButton.vue';
import WhoFace from '../shared/WhoFace.vue';
import { motionAllowed } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** `{ cast, cloth, accent }`. */
    look: { type: Object, required: true },
    being: { type: String, default: 'ai' },
    name: { type: String, default: null },
});

const { t } = useI18n();
const ui = useUiStore();
const word = (key, values) => t(`workforce.arrange.figure.${key}`, values);
const canvas = ref(null);
const isReady = ref(false);
const cannot = ref(false);
const isNear = ref(false);
let figure = null;
let isGone = false;

onMounted(async () => {
    try {
        const { openWardrobe } = await import('../../../office/wardrobe.js');
        if (isGone) return;
        figure = openWardrobe(canvas.value, {
            look: props.look, being: props.being, light: ui.resolvedTheme, motion: motionAllowed() ? 'full' : 'still',
            onReady: () => { isReady.value = true; }, onTrouble: (what) => { if (what !== 'back') cannot.value = true; },
        });
    } catch {
        if (!isGone) cannot.value = true;
    }
});
onBeforeUnmount(() => { isGone = true; figure?.close(); });
watch(() => props.look, (look) => figure?.wear(look, props.being), { deep: true });
watch(() => ui.resolvedTheme, (light) => figure?.setLight(light));
const nearer = () => { isNear.value = !isNear.value; figure?.view(isNear.value ? 'near' : 'whole'); };
</script>

<template>
  <figure class="figure">
    <div class="figure__ground" :class="{ 'is-portrait': cannot }">
      <canvas v-if="!cannot" ref="canvas" tabindex="0" role="img" :aria-label="word('label', { name: name ?? '' })" />
      <WhoFace v-if="cannot || !isReady" class="figure__face" :who="{ being, look, name: name ?? '', name_ar: name ?? '' }" :size="160" pictured />
    </div>
    <figcaption>
      <p v-if="cannot">{{ word('cannot') }}</p>
      <template v-else><UiButton size="sm" :disabled="!isReady" @click="figure?.turn()">{{ word('turn') }}</UiButton><UiButton size="sm" :disabled="!isReady" @click="figure?.steps()">{{ word('steps') }}</UiButton><UiButton size="sm" :disabled="!isReady" @click="nearer">{{ word(isNear ? 'whole' : 'near') }}</UiButton></template>
    </figcaption>
  </figure>
</template>

<style scoped>
.figure { display: grid; gap: var(--space-2); margin: 0; min-width: 0; }
.figure__ground { position: relative; display: grid; place-items: center; height: clamp(420px, calc(100dvh - 340px), 680px); overflow: hidden; border-radius: var(--corner-tile); background: var(--hq-plan-sky); }
.figure__ground.is-portrait { height: 300px; }
canvas { position: absolute; inset: 0; width: 100%; height: 100%; touch-action: pan-y; }
canvas:focus-visible { outline: 3px solid var(--hq-chosen); outline-offset: -3px; }
/* Beneath the figure, so that the ground it stands on is free. */
figcaption { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: center; }
figcaption :deep(.btn) { min-height: 40px; padding-inline: var(--space-4); }
figcaption p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 860px) { .figure__ground { height: clamp(320px, 52dvh, 480px); } }
</style>
