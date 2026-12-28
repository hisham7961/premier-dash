<script setup>
/* What work is held by: who asked for it, when, why, how far it reaches, and the way to where it is lifted. A reader who may not read the holds of the office is told since when. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { heldAs } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ is_told, asked_at, to }`, and where it is told `{ scope, kind, about, why, asked_by }` */
    hold: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.hold.${key}`, values);
const when = computed(() => formatDateTime(props.hold.asked_at, locale.value));
const by = computed(() => (props.hold.asked_by ? word('by', { name: asWritten(props.hold.asked_by.name), when: when.value }) : word('since', { when: when.value })));
</script>

<template>
  <div class="held">
    <p>{{ isolateFigures(by) }}</p>
    <template v-if="hold.is_told">
      <p>{{ word('reaches', { what: heldAs(hold, locale) }) }}</p>
      <p v-if="hold.why">{{ word('why') }} <bdi dir="auto">{{ hold.why }}</bdi></p>
      <OpenableLink v-if="hold.to" class="held__there" :to="hold.to">{{ word('there') }}</OpenableLink>
    </template>
  </div>
</template>

<style scoped>
.held { padding: var(--space-3) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; color: var(--text); background: var(--surface-sunken); border-radius: var(--radius-md); }
.held__there { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
</style>
