<script setup>
/*
 * Giving a piece of work to somebody else, from wherever the work is shown.
 *
 * Whether the reader may is the server's answer beside each piece, so nothing is drawn where it
 * would only be refused.
 */
import { computed, ref } from 'vue';
import HandOver from './HandOver.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `hand_on` as the server sends it: `{ id, kind, holder, entity, company }`, or null. */
    work: { type: Object, default: null },
    /** What the work is called, or null where its words are withheld. */
    title: { type: String, default: null },
});
const emit = defineEmits(['done']);

const { t } = useI18n();
const open = ref(false);
const handing = computed(() => (open.value && props.work ? { ...props.work, title: props.title } : null));
const act = computed(() => t(props.work && !(props.work.is_held ?? props.work.holder !== null) ? 'legal.duty.work.give' : 'legal.handOver.act'));

function given() {
    open.value = false;
    emit('done');
}
</script>

<template>
  <div v-if="work" class="hand-on">
    <UiButton size="sm" variant="ghost" :aria-label="title ? t('legal.inbox.stepOn', { step: act, what: title }) : act" @click="open = true">{{ act }}</UiButton>
    <HandOver :work="handing" @close="open = false" @done="given" />
  </div>
</template>
