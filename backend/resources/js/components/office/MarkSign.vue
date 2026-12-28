<script setup>
/*
 * The sign of a state, drawn as `office/stage/marks.js` draws it over the heads: a disc with a drawing of its
 * own, so that the counts, the plan and the lists are read with the same signs as the model, also without colour.
 */
defineProps({
    /** One of the marks of `office/contract.js`, `free` for whoever has nothing in hand, or `none`. */
    sign: { type: String, required: true },
    size: { type: Number, default: 16 },
});
</script>

<template>
  <svg class="sign" :class="`sign--${sign}`" :width="size" :height="size" viewBox="-12 -12 24 24" aria-hidden="true" focusable="false">
    <circle r="11.4" class="sign__paper" />
    <circle v-if="sign === 'free' || sign === 'off'" r="6.2" class="sign__ring" stroke-width="3.2" />
    <circle v-else-if="sign === 'none'" r="6.2" class="sign__ring" stroke-width="2.4" stroke-dasharray="2.4 2.47" />
    <circle v-else-if="sign === 'old'" r="6.2" class="sign__ring" stroke-width="4" stroke-dasharray="4.55 1.94" />
    <circle v-else r="9.1" class="sign__disc" />
    <g class="sign__draw">
      <path v-if="sign === 'waits'" d="M0-5V0H3.8" />
      <template v-else-if="sign === 'review'"><circle r="4.6" /><circle r="1.6" class="sign__dot" /></template>
      <path v-else-if="sign === 'stopped'" d="M-2.2-3.1V3.1M2.2-3.1V3.1" />
      <path v-else-if="sign === 'failed'" d="M-3.1-3.1 3.1 3.1M-3.1 3.1 3.1-3.1" />
      <path v-else-if="sign === 'done'" d="M-3.8 0-1 3.1 4-3.1" />
    </g>
  </svg>
</template>

<style scoped>
.sign { display: block; flex: none; }
.sign__paper { fill: var(--hq-sign-paper); }
.sign__ring { fill: none; stroke: var(--mark); }
.sign__disc { fill: var(--mark); }
.sign__draw { fill: none; stroke: var(--hq-sign-paper); stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; }
.sign__dot { fill: var(--hq-sign-paper); stroke: none; }
.sign {
    --mark: var(--hq-sign-off);
}
.sign--busy {
    --mark: var(--hq-sign-busy);
}
.sign--waits {
    --mark: var(--hq-sign-waits);
}
.sign--review {
    --mark: var(--hq-sign-review);
}
.sign--stopped {
    --mark: var(--hq-sign-stopped);
}
.sign--failed {
    --mark: var(--hq-sign-failed);
}
.sign--done {
    --mark: var(--hq-sign-done);
}
.sign--old {
    --mark: var(--hq-sign-old);
}
</style>
