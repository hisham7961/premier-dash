<script setup>
/*
 * The hues of every drawing, once in the document: from the light step at the top to the dark one at the foot (`hue-teal`), the same
 * from the start of the row to its end (`run-teal`), and hatching for what did not happen or is not known (`hatch-teal`).
 */
const HUES = ['petrol', 'teal', 'aqua', 'sky', 'sand', 'gold', 'coral', 'ember', 'lime', 'mute'];
</script>

<template>
  <svg class="hues" width="0" height="0" aria-hidden="true" focusable="false">
    <defs>
      <template v-for="hue in HUES" :key="hue">
        <linearGradient :id="`hue-${hue}`" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-a)` }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-b)` }" />
        </linearGradient>
        <linearGradient :id="`run-${hue}`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-b)` }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-a)` }" />
        </linearGradient>
        <linearGradient :id="`fade-${hue}`" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-b)`, stopOpacity: 0.5 }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-b)`, stopOpacity: 0.02 }" />
        </linearGradient>
        <pattern :id="`hatch-${hue}`" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
          <rect width="7" height="7" :style="{ fill: `var(--${hue}-b)`, opacity: 0.14 }" /><line x1="1" y1="0" x2="1" y2="7" :style="{ stroke: `var(--${hue}-b)` }" stroke-width="2" />
        </pattern>
        <!-- Water in a thick mark: lines that lie over each other and never cross. -->
        <pattern :id="`wave-${hue}`" width="40" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(-24)">
          <path d="M0 4.5C10 0 10 0 20 4.5S30 9 40 4.5" fill="none" stroke="#04141a" stroke-opacity="0.26" stroke-width="1.6" />
        </pattern>
      </template>
      <pattern id="hatch-plain" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
        <line x1="1" y1="0" x2="1" y2="7" style="stroke: var(--hatch)" stroke-width="1.6" />
      </pattern>
    </defs>
  </svg>
</template>

<style scoped>
.hues { position: absolute; inline-size: 0; block-size: 0; }
</style>
