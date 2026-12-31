<script setup>
/*
 * One part of a page of the center, on a dashboard that is about something else: the same answer to the same question,
 * with the days of the dashboard. A company belongs to it only where all of its books do, for a page of the center is
 * about a whole company; which ones are left out is said.
 */
import { computed, watch } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import ViewBlock from '../ViewBlock.vue';
import { addressOfView } from '../../../lib/enterprise/filters.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { enterprise } from '../../../api/enterprise.js';
import { enterpriseViews } from '../../../api/enterpriseViews.js';
import { formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    /** As the dashboard tells it: `view`, `block`, `companies` (books of Odoo) and `range`. */
    widget: { type: Object, required: true },
});
/** What the part is called on its own page, for a frame that nobody gave a name. */
const emit = defineEmits(['called']);
const { t, locale } = useI18n();
const word = (key, params) => t(`enterprise.ground.widget.${key}`, params);
const isChosen = computed(() => Boolean(props.widget.view && props.widget.block));

const read = useResource(async (signal) => {
    const { companies } = (await enterprise.center(signal)).data;
    const here = companies.filter(({ books, is_on: isOn }) => isOn && books.some((book) => props.widget.companies.includes(book)));
    const [shown, half] = [true, false].map((isWhole) => here.filter(({ books }) => books.every((book) => props.widget.companies.includes(book)) === isWhole));
    if (shown.length === 0) return { shown, half, told: null };
    const { start, end } = props.widget.range;

    return { shown, half, told: (await enterpriseViews.show(props.widget.view, { companies: shown.map(({ id }) => id).join(','), range: 'custom', start, end }, signal)).data };
}, { ready: () => isChosen.value, also: () => props.widget.block });
watch(() => JSON.stringify([props.widget.view, props.widget.companies, props.widget.range]), () => { if (isChosen.value) read.load(); }, { immediate: true });

const answer = computed(() => read.data.value);
const told = computed(() => answer.value?.told ?? null);
const block = computed(() => told.value?.blocks.find(({ key }) => key === props.widget.block) ?? null);
watch(() => (block.value ? sentenceOf(block.value.title, locale.value) : null), (name) => emit('called', name), { immediate: true });
/** A part that is closed or failed is still a part of the page. It is only gone where neither says its name. */
const isAmong = (sentences) => sentences.some((one) => one.block === props.widget.block);
const isClosed = computed(() => isAmong(told.value.withheld));
const hasFailed = computed(() => isAmong(told.value.gaps));
const names = (some) => formatList(some.map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value);
</script>

<template>
  <p v-if="!isChosen" class="part__quiet">{{ word('choose') }}</p>
  <ResourceState v-else :resource="read" :rows="3">
    <div v-if="answer" class="answered">
      <p v-if="told === null" class="part__quiet">{{ word('noCompany') }}</p>
      <template v-else>
        <p class="part__of">
          <OpenableLink :to="addressOfView(told.view, answer.shown.map(({ id }) => id))">{{ sentenceOf(told.view.title, locale) }}</OpenableLink>
          <StatusChip v-if="told.state !== 'ready'" :tone="['empty', 'withheld'].includes(told.state) ? 'neutral' : 'warning'" :label="t(`enterprise.ground.state.${told.state}`)" />
        </p>
        <ViewBlock v-if="block" :block="block" :companies="told.asked.companies" quiet />
        <p v-else-if="isClosed" class="part__quiet">{{ word('closed') }}</p>
        <p v-else-if="hasFailed" class="part__quiet">{{ word('failed') }} <UiButton size="sm" variant="secondary" @click="read.load()">{{ t('app.retry') }}</UiButton></p>
        <p v-else class="part__quiet">{{ word(told.blocks.length === 0 ? 'nothing' : 'gone') }}</p>
      </template>
      <p v-if="answer.half.length > 0" class="part__quiet">{{ word('half', { companies: names(answer.half) }) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.answered { display: grid; gap: var(--space-2); min-width: 0; }
.part__of { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.part__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
