<script setup>
/*
 * What came out of work that was asked for: the lines of its result, what they rest on, where two sources say
 * otherwise and what stayed unknown. Without a result it says how the work stands, and never that there is one.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `came_out` or `gave` of the server, or null while nothing counts yet. */
    came: { type: Object, default: null },
    /** The work it belongs to: `{ stage, to, why }`. */
    order: { type: Object, default: null },
    /** Its first line and the way to it, where several stand under each other. */
    brief: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const rests = computed(() => (props.came === null ? [] : [
    props.came.sources > 0 ? tn('workforce.talk.came.sources', props.came.sources) : t('workforce.talk.came.noSources'),
    ...(props.came.unknown > 0 ? [tn('workforce.talk.came.unknown', props.came.unknown)] : []),
    ...(props.came.as_of ? [t('workforce.parts.when.asOf', { when: formatDateTime(props.came.as_of, locale.value) })] : []),
]));
</script>

<template>
  <div class="came">
    <template v-if="came === null">
      <StateMark v-if="order" of="order" :state="order.stage" :why="saidIn(order.why, locale)" />
      <OpenableLink v-if="order?.to" class="came__way" :to="order.to">{{ t('workforce.talk.came.openWork') }}</OpenableLink>
    </template>
    <p v-else-if="came.withheld" class="came__note">{{ t('workforce.talk.came.withheld') }}</p>
    <template v-else-if="brief">
      <p v-if="came.lines.length > 0" class="came__line">{{ isolateFigures(saidIn(came.lines[0], locale)) }}</p>
      <OpenableLink v-if="came.to" class="came__way" :to="came.to">{{ t('workforce.talk.came.open') }}</OpenableLink>
    </template>
    <template v-else>
      <FirstFew v-slot="{ rows }" :rows="came.lines" :most="4"><p v-for="(line, i) in rows" :key="i" class="came__line">{{ isolateFigures(saidIn(line, locale)) }}</p></FirstFew>
      <p class="came__rests"><span v-for="one in rests" :key="one">{{ isolateFigures(one) }}</span></p>
      <OpenableLink v-if="came.to" class="came__way" :to="came.to">{{ t('workforce.talk.came.open') }}</OpenableLink>
    </template>
  </div>
</template>

<style scoped>
.came { display: grid; gap: var(--space-1); justify-items: start; min-width: 0; }
.came__line { max-width: 68ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.came__rests { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.came__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.came__way { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
