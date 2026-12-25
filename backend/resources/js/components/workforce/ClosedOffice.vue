<script setup>
/*
 * Why no page of the center stands here: it is off, no office is theirs, the address names one that is not,
 * this company has none yet, or it is off, held in part or not permitted.
 */
import { computed } from 'vue';
import OpenableLink from '../legal/OpenableLink.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    why: { type: String, required: true }, // off | none | stranger | unopened | offHere | part | refused
    office: { type: Object, default: null },
});
/** Goes on without the office the address named. */
defineEmits(['forget']);

const { t, locale } = useI18n();
const opens = useOpenable();

const STATES = { off: 'off', none: 'empty', stranger: 'forbidden', unopened: 'empty', offHere: 'off', part: 'forbidden', refused: 'forbidden' };
const TURNED = ['off', 'offHere', 'unopened'];

const mayTurn = computed(() => TURNED.includes(props.why) && opens('/workforce/settings') !== null);
const called = computed(() => ({ office: props.office === null ? '' : asWritten(inLocale(props.office, 'name', locale.value)) }));
const body = computed(() => t(`workforce.shell.closed.${props.why}${TURNED.includes(props.why) && !mayTurn.value ? 'Ask' : 'Body'}`));
</script>

<template>
  <StateBlock :state="STATES[why]" page :title="t(`workforce.shell.closed.${why}Title`, called)" :body="body">
    <OpenableLink v-if="mayTurn" class="closed__way" to="/workforce/settings">{{ t('workforce.shell.closed.toSettings') }}</OpenableLink>
    <UiButton v-if="why === 'stranger'" size="sm" @click="$emit('forget')">{{ t('workforce.shell.closed.toOwn') }}</UiButton>
  </StateBlock>
</template>

<style scoped>
.closed__way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
