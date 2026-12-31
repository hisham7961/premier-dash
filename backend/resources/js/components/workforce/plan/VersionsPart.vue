<script setup>
/* The versions of a plan, the latest first: who made each and why, who said yes, a line or two each, the last three before the others, and each as it was, read when it is asked for. */
import { ref } from 'vue';
import FirstFew from '../../FirstFew.vue';
import PlanPart from './PlanPart.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateBlock from '../../StateBlock.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({ project: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.project.${key}`, values);
const office = useWorkforceApi();
const name = (who) => asWritten(inLocale(who, 'name', locale.value));

/** Who said yes to it, or else who made it. */
const saidOf = (one) => (one?.accepted_as ? word(`acceptedBy.${one.accepted_as}`, { name: name(one.accepted_by) }) : one?.by ? word('planned', { name: name(one.by) }) : null);

/** The number of the version that is open, and the version once it is there. */
const open = ref(null);
const version = ref(null);
const state = ref('loading');

async function read(number) {
    open.value = number;
    version.value = null;
    state.value = 'loading';
    try {
        const { data } = await office.get(`/projects/${props.project.id}/plans/${number}`);
        if (open.value === number) version.value = data;
    } catch (error) {
        state.value = error.status === 0 ? 'offline' : 'error';
    }
}
</script>

<template>
  <FirstFew v-slot="{ rows }" :rows="project.plans" :most="3">
    <ul class="versions">
      <li v-for="one in rows" :key="one.number">
        <p class="versions__head"><strong>{{ isolateFigures(word('version', { n: one.number })) }}</strong> <StateMark of="plan" :state="one.state" /></p>
        <UiButton size="sm" variant="ghost" class="versions__see" @click="read(one.number)">{{ word('see') }}</UiButton>
        <p class="versions__said"><span v-if="saidOf(one)">{{ saidOf(one) }}</span> <SinceWhen :on="one.accepted_at ?? one.at" /></p>
        <p v-if="one.because"><bdi>{{ word('because', { why: one.because }) }}</bdi></p>
      </li>
    </ul>
  </FirstFew>
  <UiModal :open="open !== null" size="lg" :title="word('older', { n: open ?? '' })" @close="open = null">
    <PlanPart v-if="version" :plan="version" :title="saidOf(project.plans.find(({ number }) => number === open))" />
    <StateBlock v-else :state="state" :rows="6" @retry="read(open)" />
  </UiModal>
</template>

<style scoped>
.versions { margin: 0; padding: 0; list-style: none; }
.versions li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-2) 0; }
.versions li:first-child { padding-block-start: 0; }
.versions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.versions .versions__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.versions__see { grid-row: span 2; margin-inline-end: calc(-1 * var(--space-3)); }
.versions p ~ p:not(.versions__said) { grid-column: 1 / -1; }
.versions .versions__said { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.versions strong { font-weight: 500; color: var(--text); }
</style>
