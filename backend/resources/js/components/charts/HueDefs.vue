<script setup>
/*
 * The hues of every drawing, once in the document: from the light step at the top to the dark one at the foot (`hue-teal`), the same
 * from the start of the row to its end (`run-teal`), and hatching for what did not happen or is not known (`hatch-teal`). Each is written
 * when the first drawing asks for it (`fillOf` in looks.js); what a sheet of styles names by itself stands from the start.
 */
import { asked, fillOf, groundOf } from './looks.js';

fillOf('wave', 'lime'); // `--now-fill` of the sheet of tokens
</script>

<template>
  <svg class="hues" width="0" height="0" aria-hidden="true" focusable="false">
    <defs>
      <template v-for="{ id, way, hue } in asked" :key="id">
        <linearGradient v-if="way === 'hue'" :id="id" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-lit)` }" /><stop offset="0.42" :style="{ stopColor: `var(--${hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-deep)` }" />
        </linearGradient>
        <linearGradient v-else-if="way === 'run'" :id="id" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-deep)` }" /><stop offset="0.5" :style="{ stopColor: groundOf(hue) }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-lit)` }" />
        </linearGradient>
        <linearGradient v-else-if="way === 'fade'" :id="id" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :style="{ stopColor: `var(--${hue}-hue)`, stopOpacity: 0.62 }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-hue)`, stopOpacity: 0.04 }" />
        </linearGradient>
        <pattern v-else-if="way === 'hatch'" :id="id" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
          <rect width="2.6" height="7" :style="{ fill: `var(--${hue}-hue)` }" />
        </pattern>
        <!-- Water: what stands now, in the hue it stands in. -->
        <pattern v-else :id="id" width="34" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(-24)">
          <rect width="34" height="10" :style="{ fill: `var(--${hue}-hue)` }" /><path d="M-2 5C4 1 11 1 17 5S30 9 36 5" fill="none" :style="{ stroke: `var(--${hue}-deep)` }" stroke-width="2.4" />
        </pattern>
      </template>
      <pattern id="wave-ink" width="34" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(-24)">
        <rect width="34" height="10" style="fill: var(--now)" /><path d="M-2 5C4 1 11 1 17 5S30 9 36 5" fill="none" style="stroke: var(--signal)" stroke-width="2.4" />
      </pattern>
      <pattern id="hatch-plain" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="1.6" height="7" style="fill: var(--hatch)" /></pattern>
    </defs>
  </svg>
</template>

<!-- The marks of every drawing: here, because this part stands once around the whole application. -->
<style src="./marks.css"></style>
<style scoped>
.hues { position: absolute; inline-size: 0; block-size: 0; }
</style>
