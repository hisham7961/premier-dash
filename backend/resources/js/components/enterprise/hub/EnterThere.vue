<script setup>
/*
 * The address and the secret of a door, said once, for whoever enters them at the provider. Neither can be asked for again,
 * so the first attempt to close it without having copied everything says so, and the second is taken at its word.
 */
import { computed, ref, watch } from 'vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { say } from '../../../lib/enterprise/hub.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What the server answered: `{ address, secret, how, secret_by }`, or null while there is nothing to show. */
    made: { type: Object, default: null },
});
const emit = defineEmits(['close']);

const { t, locale } = useI18n();
const word = (key) => t(`enterprise.hub.messages.once.${key}`);
const fields = ref({});
const copied = ref([]);
const warned = ref(false);
const parts = computed(() => ['address', 'secret'].filter((key) => props.made?.[key]));
const isAll = computed(() => parts.value.every((key) => copied.value.includes(key)));
watch(() => props.made, () => { copied.value = []; warned.value = false; });

const has = (key) => { if (!copied.value.includes(key)) copied.value = [...copied.value, key]; };
async function copy(key) {
    try {
        await navigator.clipboard.writeText(props.made[key]);
        has(key);
    } catch {
        // A browser that gives no clipboard to this page still copies what is selected in it.
        fields.value[key]?.select();
        document.execCommand('copy');
    }
}

function leave() {
    if (isAll.value || warned.value) emit('close');
    else warned.value = true;
}
</script>

<template>
  <UiModal :open="made !== null" :title="word('title')" @close="leave">
    <div class="once">
      <p>{{ word('body') }}</p>
      <div v-for="key in parts" :key="key" class="once__one">
        <label :for="`once-${key}`">{{ word(key) }}</label>
        <textarea :id="`once-${key}`" :ref="(field) => { fields[key] = field; }" dir="ltr" :rows="2" readonly autocomplete="off" spellcheck="false" :value="made[key]" @focus="$event.target.select()" @copy="has(key)" />
        <UiButton size="sm" :variant="copied.includes(key) ? 'secondary' : 'primary'" :aria-label="`${word('copy')}: ${word(key)}`" @click="copy(key)">{{ word(copied.includes(key) ? 'copied' : 'copy') }}</UiButton>
      </div>
      <template v-if="made?.address && made.how"><h3>{{ word('where') }}</h3><p>{{ say(made.how, locale) }}</p></template>
      <p v-if="made?.address && made.secret_by === 'theirs'">{{ word('then') }}</p>
      <p v-if="warned && !isAll" class="once__warning" role="alert">{{ word('unread') }}</p>
    </div>
    <template #footer>
      <span class="sr-only" role="status">{{ copied.length > 0 ? word('copied') : '' }}</span>
      <UiButton variant="secondary" @click="leave">{{ word(warned && !isAll ? 'leaveAnyway' : 'leave') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.once { display: grid; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.once p, .once h3 { margin: 0; }
.once h3 { font-size: var(--type-1); font-weight: 500; margin-bottom: calc(-1 * var(--space-3)); }
.once__one { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: var(--space-2) var(--space-2); }
.once__one label { font-weight: 500; }
.once__one textarea { grid-column: 1 / -1; inline-size: 100%; padding: var(--space-3) var(--space-3); resize: none; border: 1px solid var(--border-control); border-radius: var(--radius-md); background: var(--surface-sunken); color: var(--text); font-family: var(--font-mono, monospace); font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.once__one button { grid-column: 2; grid-row: 1; }
.once .once__warning { font-weight: 500; color: var(--danger-text); }
</style>
