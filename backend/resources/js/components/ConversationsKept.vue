<script setup>
/*
 * How long conversations with the assistant are kept.
 *
 * What a period would take is asked as it is written, and it can be saved only once that stands on the page:
 * a number of conversations and a day. The server says no more of them, and neither does this.
 */
import { computed, ref, watch } from 'vue';
import RefusalNote from './legal/RefusalNote.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import UiCard from './UiCard.vue';
import UiField from './UiField.vue';
import UiInput from './UiInput.vue';
import UiSwitch from './UiSwitch.vue';
import { ai } from '../api/endpoints.js';
import { formatDate } from '../lib/format.js';
import { isolateFigures } from './figureText.js';
import { refusalsOf } from '../lib/refusals.js';
import { useAct } from '../composables/useAct.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`ai.kept.${key}`, values);
const { busy, refusals, run, forget } = useAct();

const held = ref(null);
const failed = ref(false);
const isOpen = ref(false);
const ends = ref(false);
const days = ref('');
const because = ref('');
/** What the period on the page would do, and why the server would not have it. */
const outlook = ref(null);
const notThat = ref([]);

async function load() {
    failed.value = false;
    try {
        held.value = (await ai.conversationsKept()).data;
    } catch {
        failed.value = true;
    }
}
load();

const isNumber = computed(() => /^\d{1,5}$/.test(String(days.value).trim()));
const wanted = computed(() => (ends.value ? Number(days.value) : null));
const isAnother = computed(() => held.value !== null && (!ends.value || isNumber.value) && wanted.value !== held.value.days);

let asked = 0;
let soon = null;
watch([ends, days, isOpen], () => {
    outlook.value = null;
    notThat.value = [];
    forget();
    clearTimeout(soon);
    asked += 1;
    if (isOpen.value && isAnother.value) soon = setTimeout(look, ends.value ? 400 : 0, asked);
});
async function look(mine) {
    try {
        const { data } = await ai.conversationsKeptOutlook(wanted.value);
        if (mine === asked) outlook.value = data.outlook;
    } catch (error) {
        if (mine === asked) notThat.value = refusalsOf(error, t, locale.value);
    }
}

function change() {
    ends.value = held.value.days !== null;
    days.value = held.value.days === null ? '' : String(held.value.days);
    because.value = '';
    isOpen.value = true;
}

async function save() {
    const done = await run(async () => {
        held.value = (await ai.keepConversations({ days: wanted.value, because: because.value.trim() })).data;
    });
    if (!done) return;
    isOpen.value = false;
    useUiStore().toast(word('saved'), 'success');
}

const now = computed(() => (held.value.days === null ? word('always') : tn('ai.kept.days', held.value.days, { n: held.value.days })));
const day = (one) => formatDate(one, locale.value);
const would = computed(() => {
    const { days: period, before, would_go: go, still_needed: needed, first_night: night, a_night: most } = outlook.value;
    if (period === null) return [word('noneGoes')];

    const when = { n: go, day: day(before), night: day(night), most };
    if (go > 0) {
        return [go > most ? word('goesByAndBy', when) : tn('ai.kept.goes', go, when), ...(needed > 0 ? [tn('ai.kept.stays', needed, { n: needed })] : [])];
    }

    return needed > 0 ? [word('noneTheFirstNight'), tn('ai.kept.onlyStays', needed, { n: needed, day: day(before) })] : [word('nothingGoes', { day: day(before) })];
});
</script>

<template>
  <UiCard :title="word('title')">
    <StateBlock v-if="failed" state="error" @retry="load" />
    <StateBlock v-else-if="held === null" state="loading" :rows="2" />
    <div v-else class="kept">
      <p class="kept__now">{{ isolateFigures(now) }}</p>
      <p class="kept__note">{{ word('note') }}</p>
      <div v-if="!isOpen"><UiButton @click="change">{{ word('change') }}</UiButton></div>
      <form v-else class="kept__form" @submit.prevent="save">
        <UiSwitch v-model="ends" :label="word('ends')" />
        <UiField v-if="ends" :label="word('period')" :hint="word('periodHint', { least: held.least, most: held.most })" for-id="kept-days" required>
          <UiInput id="kept-days" v-model="days" inputmode="numeric" numeric :invalid="notThat.length > 0" />
        </UiField>
        <RefusalNote :reasons="notThat" />
        <div v-if="outlook" class="kept__would" role="status">
          <p v-for="line in would" :key="line">{{ isolateFigures(line) }}</p>
        </div>
        <UiField :label="word('because')" :hint="word('becauseHint')" for-id="kept-because" required>
          <UiInput id="kept-because" v-model="because" />
        </UiField>
        <RefusalNote :reasons="refusals" />
        <div class="kept__acts">
          <UiButton type="submit" variant="primary" :loading="busy" :disabled="outlook === null || because.trim().length < 3">{{ word('save') }}</UiButton>
          <UiButton variant="ghost" :disabled="busy" @click="isOpen = false">{{ word('leave') }}</UiButton>
        </div>
      </form>
    </div>
  </UiCard>
</template>

<style scoped>
.kept, .kept__form { display: grid; gap: var(--space-3); }
.kept__form { max-width: 32rem; }
.kept p { margin: 0; line-height: var(--leading-body); }
.kept__now { font-weight: 500; }
.kept__note { font-size: var(--type-1); color: var(--text-muted); max-width: 65ch; }
.kept__would { display: grid; gap: var(--space-1); padding: var(--space-3) var(--space-4); border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-sunken); font-size: var(--type-1); }
.kept__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
