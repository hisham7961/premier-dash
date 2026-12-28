<script setup>
/* The one switch each of research on the web, a provider and a model has. The older pages turn the same ones, and they hold beyond this office. */
import PageSection from '../../PageSection.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ switches: { type: Array, required: true } });
defineEmits(['turn']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.emergency.${key}`, values);
</script>

<template>
  <PageSection :title="word('switches')" :subtitle="word('switchesNote')">
    <ul class="switches">
      <li v-for="one in switches" :key="`${one.what.key} ${one.id}`">
        <div>
          <p class="switches__name">{{ nameOf(one.what, locale) }}<template v-if="one.name">: <bdi>{{ inLocale(one, 'name', locale) }}</bdi></template></p>
          <p v-if="one.stopped" class="switches__quiet">{{ isolateFigures(word('since', { what: nameOf(one.stopped.what, locale), when: formatDateTime(one.stopped.since, locale) })) }} <bdi v-if="one.stopped.because">{{ one.stopped.because }}</bdi></p>
        </div>
        <StateMark of="office" :state="one.on ? 'on' : 'off'" />
        <UiButton size="sm" :aria-label="`${word(one.on ? 'turnOff' : 'turnOn')}: ${inLocale(one, 'name', locale) ?? nameOf(one.what, locale)}`" @click="$emit('turn', one)">{{ word(one.on ? 'turnOff' : 'turnOn') }}</UiButton>
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.switches { margin: 0; padding: 0; list-style: none; }
.switches > li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-2) var(--space-4); align-items: center; padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.switches > li:last-child { border-block-end: 0; }
.switches > li > div { grid-column: 1 / -1; min-width: 0; }
.switches p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.switches p.switches__quiet { font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 760px) { .switches > li { grid-template-columns: minmax(0, 1fr) 140px 120px; } .switches > li > div { grid-column: auto; } }
</style>
