<script setup>
/* The feasibility papers on an opportunity. A first one begins with what it is about and one way to do it: everything else it lacks is named in it. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../CenterRegion.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PaperList from './PaperList.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { usePaperForms } from '../../../composables/usePaperForms.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const router = useRouter();
const word = (key) => t(`strategy.chances.papers.${key}`);
const dialog = useDialog((answer) => router.push(`/strategy/papers/${answer.data.id}`));
const { first } = usePaperForms();
const mayWrite = computed(() => props.one.may.prepare && props.one.may.see_money && !props.one.is_settled && !props.one.waits_for && props.one.joined_to === null);
const begin = () => dialog.ask(() => first(props.one, inLocale(props.one, 'title', locale.value)));
</script>

<template>
  <CenterRegion :title="word('ofThis')" :subtitle="word('ofThisNote')">
    <template v-if="mayWrite && one.papers.length > 0" #actions><UiButton size="sm" @click="begin">{{ word('begin') }}</UiButton></template>
    <PaperList v-if="one.papers.length > 0" :papers="one.papers" of-one />
    <NothingYet v-else :text="word('noneOfThis')"><UiButton v-if="mayWrite" size="sm" @click="begin">{{ word('begin') }}</UiButton></NothingYet>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>
