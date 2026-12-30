<script setup>
/*
 * One line that runs at a gate: it passes, passes with a mark, stops before it because a person has to let it through, or ends
 * at it. What has no force yet, or none any more, is hatched. It is a picture only, so the words stand beside it; what waits
 * before the gate comes in by the slot.
 */
defineProps({
    effect: { type: String, required: true }, // proceeded | released | warned | held | blocked
    /** It holds: the policy is in force, or it really happened. */
    solid: { type: Boolean, default: true },
    /** It leads its page, and has no other line above or under it. */
    big: { type: Boolean, default: false },
});
</script>

<template>
  <div class="gate" :class="[`gate--${effect}`, { 'gate--big': big, 'gate--open': !solid }]">
    <i class="gate__line" aria-hidden="true" />
    <span v-if="$slots.default" class="gate__queue"><slot /></span>
    <i class="gate__post" aria-hidden="true" />
  </div>
</template>

<style scoped>
.gate { --hue: var(--teal); --at: 66%; --thick: 6px; --post: 8px; --hole: 14px; position: relative; align-self: stretch; min-block-size: 44px; }
.gate--warned { --hue: var(--amber); }
.gate--held { --hue: var(--orchid); }
.gate--blocked { --hue: var(--coral); }
.gate--big { --thick: 26px; --post: 18px; --hole: 27px; flex: 1 1 auto; min-block-size: 132px; max-block-size: 236px; margin-block: auto; }
.gate__line { position: absolute; inset-inline: 0; inset-block-start: calc(50% - var(--thick) / 2); block-size: var(--thick); border-radius: calc(var(--thick) / 2); background: var(--hue); transform-origin: 0 50%; animation: gate-runs var(--time-slow) var(--spring) backwards; }
[dir='rtl'] .gate__line { transform-origin: 100% 50%; }
.gate--open .gate__line { background: repeating-linear-gradient(135deg, var(--hue) 0 3px, transparent 3px 7px); }
.gate--held .gate__line, .gate--blocked .gate__line { inset-inline-end: calc(100% - var(--at)); border-end-end-radius: 0; border-start-end-radius: 0; }
.gate__post { position: absolute; inset-block: 0; inset-inline-start: var(--at); inline-size: var(--post); background: linear-gradient(to bottom, var(--groove) 0 calc(50% - var(--hole)), transparent 0 calc(50% + var(--hole)), var(--groove) 0); }
/* Alone in its piece, it keeps clear of the words over and under it. */
.gate--big .gate__post { inset-block: var(--space-3); border-radius: calc(var(--post) / 2); }
.gate--held .gate__post { background: repeating-linear-gradient(135deg, var(--hue) 0 3px, transparent 3px 6px); }
.gate--blocked .gate__post { background: var(--hue); }
.gate--open.gate--blocked .gate__post { background: repeating-linear-gradient(45deg, var(--hue) 0 3px, transparent 3px 6px); }
.gate--warned .gate__post::after { --dot: calc(var(--post) * 1.8 + 4px); content: ''; position: absolute; inset-block-start: calc(50% - var(--dot) / 2); inset-inline-start: calc((var(--post) - var(--dot)) / 2); box-sizing: border-box; inline-size: var(--dot); block-size: var(--dot); border: 4px solid var(--surface); border-radius: 50%; background: var(--hue); }
.gate__queue { position: absolute; inset-block-start: calc(50% - 22px); inset-inline-end: calc(100% - var(--at) - 4px); display: flex; }
@media (max-width: 640px) { .gate--big { min-block-size: 124px; } }
@keyframes gate-runs { from { transform: scaleX(0); } }
@media (prefers-reduced-motion: reduce) { .gate__line { animation: none; } }
</style>
