<script setup>
/* One scenario as it was kept: what came of it, its three cases, and what may be done with it. It never changes; another try is another one. */
import { computed, ref, watch } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import ViewBlock from '../ViewBlock.vue';
import { formatDateRange } from '../../../lib/format.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';
import { whatIfModels as api } from '../../../api/whatIfModels.js';

const props = defineProps({ id: { type: Number, required: true }, companies: { type: String, required: true }, known: { type: Array, default: () => [] } });
const emit = defineEmits(['back', 'another', 'gone']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const answer = useResource((signal) => api.scenario(props.id, props.companies, signal));
const one = computed(() => answer.data.value?.data ?? null);
const isBusy = ref(false);
const isForgetting = ref(false);
watch(() => [props.id, props.companies], () => { answer.clear(); answer.load(); }, { immediate: true });
const dialog = useDialog(() => (isForgetting.value ? emit('gone') : answer.load()));

async function again() {
    isBusy.value = true;
    try {
        useUiStore().toast(said((await api.again(props.id, props.companies)).data.said));
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        isBusy.value = false;
    }
}
const boards = computed(() => props.known.filter(({ id }) => one.value.companies.includes(id)));
const ask = () => { isForgetting.value = false; dialog.ask({
    title: word('board'), body: word('boardHow'), action: word('board'), said: word('boardDone'), held: { company: boards.value[0]?.id ?? one.value.companies[0] },
    fields: boards.value.length > 1 ? [{ key: 'company', type: 'choice', label: word('boardOf'), options: boards.value.map((of) => ({ value: of.id, label: locale.value === 'ar' ? of.name_ar : of.name })), required: true }] : [],
    send: (body) => api.ask(props.id, props.companies, body.company ?? one.value.companies[0]),
}); };
const forget = () => { isForgetting.value = true; dialog.ask({ title: word('forget'), body: word('forgetHow'), action: word('forget'), said: word('forgotten'), danger: true, fields: [], send: () => api.forget(props.id, props.companies) }); };
</script>

<template>
  <div class="kept">
    <UiButton variant="ghost" size="sm" @click="emit('back')">{{ word('back') }}</UiButton>
    <ResourceState :resource="answer" :rows="8">
      <template v-if="one">
        <header class="kept__head">
          <h2><bdi>{{ one.name }}</bdi></h2>
          <p>{{ said(one.question) }} {{ formatDateRange(one.starts_on, one.ends_on, locale) }}. {{ one.is_mine ? word('mine') : word('of', { name: one.author ?? '' }) }}.<template v-if="one.follows">{{ ' ' }}{{ word('followsOn', { name: one.follows.name }) }}.</template></p>
          <p v-if="one.description"><bdi>{{ one.description }}</bdi></p>
        </header>
        <NothingYet v-if="!one.is_open" :text="said(one.closed)" />
        <template v-else>
          <div class="kept__acts">
            <UiButton @click="emit('another', one)">{{ word('another') }}</UiButton>
            <UiButton v-if="one.decisions.length === 0 && auth.can('strategy.view')" @click="ask">{{ word('board') }}</UiButton>
            <OpenableLink v-for="decision in one.decisions" :key="decision.id" :to="decision.link">{{ word('decision') }}</OpenableLink>
            <UiButton variant="ghost" :loading="isBusy" @click="again">{{ word('again') }}</UiButton>
            <UiButton v-if="one.is_mine" variant="ghost" @click="forget">{{ word('forget') }}</UiButton>
          </div>
          <ViewBlock v-for="block in [...one.came, ...one.blocks]" :key="block.key" :block="block" />
          <p class="kept__method">{{ said(one.method) }}</p>
        </template>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.kept { display: grid; gap: var(--space-4); justify-items: stretch; }
.kept > :first-child { justify-self: start; }
.kept__head h2 { margin: 0; font-size: var(--type-4); }
.kept__head p, .kept__method { margin: var(--space-1) 0 0; line-height: var(--leading-body); color: var(--text-muted); }
.kept__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
</style>
