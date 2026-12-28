<script setup>
/* Lines somebody or something proposed, in three kinds: those that wait for a person, those that went in by themselves and were looked at by nobody, and those a person answered. */
import { computed, ref, watch } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { SURE } from '../../../lib/enterprise/builder.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ lines: { type: Array, required: true }, busy: { type: Boolean, default: false }, mayWrite: { type: Boolean, default: false } });
defineEmits(['answer']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.lines.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const waiting = computed(() => props.lines.filter(({ state }) => state === 'waiting'));
const chosen = ref([]);
watch(() => props.lines, () => { chosen.value = []; });
const all = computed({ get: () => waiting.value.length > 0 && chosen.value.length === waiting.value.length, set: (on) => { chosen.value = on ? waiting.value.map(({ id }) => id) : []; } });
const written = (value) => (typeof value === 'string' ? value : JSON.stringify(value));
const stood = computed(() => props.lines.filter(({ state }) => state === 'stood'));
const settled = computed(() => props.lines.filter(({ state }) => !['waiting', 'stood'].includes(state)).map((one) => ({ key: one.id, name: say(one.where), about: [written(one.value), say(one.because)], state: say(one.state_label), tone: one.state === 'taken' ? 'positive' : 'neutral' })));
</script>

<template>
  <div class="lines">
    <template v-if="waiting.length > 0">
      <label v-if="mayWrite" class="all"><input v-model="all" type="checkbox" /> {{ word('all') }}</label>
      <ul class="waiting">
        <li v-for="one in waiting" :key="one.id">
          <input v-if="mayWrite" :id="`line-${one.id}`" v-model="chosen" type="checkbox" :value="one.id" />
          <div>
            <label :for="`line-${one.id}`" class="where">{{ say(one.where) }}</label>
            <code dir="ltr">{{ written(one.value) }}</code>
            <p>{{ say(one.because) }} <StatusChip :tone="SURE[one.sure]" :label="say(one.sure_label)" /> <span class="quiet">{{ say(one.by) }}</span></p>
            <blockquote v-if="one.passage"><bdi>{{ one.passage }}</bdi></blockquote>
            <p v-if="one.source" class="quiet"><bdi dir="ltr">{{ one.source }}</bdi></p>
          </div>
        </li>
      </ul>
      <div v-if="mayWrite" class="acts">
        <UiButton variant="primary" :loading="busy" :disabled="chosen.length === 0" @click="$emit('answer', { take: chosen, leave: [] })">{{ word('take') }}</UiButton>
        <UiButton :disabled="busy || chosen.length === 0" @click="$emit('answer', { take: [], leave: chosen })">{{ word('leave') }}</UiButton>
      </div>
    </template>
    <section v-if="stood.length > 0" class="stood">
      <h3>{{ word('stood', { n: stood.length }) }}</h3>
      <p class="quiet">{{ word('stoodSays') }}</p>
      <ul class="waiting">
        <li v-for="one in stood" :key="one.id">
          <div>
            <span class="where">{{ say(one.where) }}</span>
            <code dir="ltr">{{ written(one.value) }}</code>
            <p>{{ say(one.because) }} <StatusChip :tone="SURE[one.sure]" :label="say(one.sure_label)" /> <span class="quiet">{{ say(one.by) }}</span></p>
            <blockquote v-if="one.passage"><bdi>{{ one.passage }}</bdi></blockquote>
            <p v-if="one.source" class="quiet"><bdi dir="ltr">{{ one.source }}</bdi></p>
          </div>
        </li>
      </ul>
      <div v-if="mayWrite" class="acts"><UiButton :disabled="busy" @click="$emit('answer', { take: stood.map(({ id }) => id), leave: [] })">{{ word('right') }}</UiButton></div>
    </section>
    <FoldedPart v-if="settled.length > 0" :label="word('settled', { n: settled.length })"><RowList :rows="settled" bare /></FoldedPart>
  </div>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-3); }
.waiting { list-style: none; margin: 0; padding: 0; border-block-start: 1px solid var(--border); }
.waiting li { display: flex; gap: var(--space-3); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.waiting li > div { display: grid; gap: var(--space-1); min-inline-size: 0; }
.waiting p { margin: 0; font-size: var(--type-1); }
.waiting input, .all input { inline-size: 18px; block-size: 18px; margin-block-start: var(--space-1); flex: none; accent-color: var(--brand-ink); }
.all { display: flex; gap: var(--space-2); align-items: center; min-block-size: 32px; font-size: var(--type-1); }
.where { font-weight: 500; font-size: var(--type-1); }
code { overflow-wrap: anywhere; font-size: var(--type-1); text-align: start; }
blockquote { white-space: pre-line; margin: 0; padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border); font-size: var(--type-1); color: var(--text-muted); overflow-wrap: anywhere; }
.quiet { color: var(--text-muted); font-size: var(--type-1); overflow-wrap: anywhere; }
.stood { display: grid; gap: var(--space-2); }
.stood h3 { margin: 0; font-size: var(--type-2); }
.stood > .quiet { margin: 0; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
