<script setup>
/*
 * The assistant of whoever reads: speaking with it, what waits for them, and in ticks what it may see and use,
 * with what each tick means. Nothing is allowed until it is ticked, and it approves nothing and speaks for nobody.
 */
import { computed, ref, watch } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TalkWith from '../../../components/workforce/shared/TalkWith.vue';
import TickList from '../../../components/legal/TickList.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { numberOf } from '../../../lib/workforce/talk.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.assistant.${key}`, values);
const office = useWorkforceApi();
const read = useWorkforceResource((ask) => ask('/assistant'));
const mine = computed(() => read.data.value?.data ?? null);
const assistant = computed(() => mine.value?.assistant ?? null);

const asks = useAct();
const ask = () => asks.run(async () => { await office.post('/assistant'); await read.load(); });

const held = computed(() => (mine.value?.offered ?? []).filter(({ allowed }) => allowed).map(({ permission }) => permission));
const ticked = ref([]);
watch(held, (now) => { ticked.value = [...now]; }, { immediate: true });
const called = (one) => asWritten(inLocale(one, 'name', locale.value));
const ticks = computed(() => mine.value.offered.map((one) => ({
    value: one.permission, label: inLocale(one, 'name', locale.value),
    body: [inLocale(one, 'says', locale.value), one.opens.length > 0 ? word('usedFor', { skills: formatList(one.opens.map((its) => saidIn(its, locale.value)), locale.value) }) : word('readsOnly')].join(' '),
})));
const given = computed(() => mine.value.offered.filter(({ permission, allowed }) => !allowed && ticked.value.includes(permission)));
const taken = computed(() => mine.value.offered.filter(({ permission, allowed }) => allowed && !ticked.value.includes(permission)));
const isChanged = computed(() => given.value.length + taken.value.length > 0);
/** A piece of work that stands on two of them is cancelled once, so the numbers are told one by one and not added up. */
const cancels = computed(() => taken.value.filter(({ open_work: open }) => open > 0).map((one) => tn('workforce.talk.assistant.cancels', one.open_work, { name: called(one) })));
const saves = useAct();
async function save() {
    if (!await saves.run(async () => { await office.put('/assistant', { permissions: ticked.value }); })) return;
    useUiStore().toast(word('saved'), 'success');
    await read.load();
}

const WAITS = [['asks_you', '/workforce/work'], ['to_review', '/workforce/quality/reviews'], ['yours', '/workforce/work'], ['stands_still', '/workforce/work']];
const waits = computed(() => [
    ...WAITS.map(([key, to]) => ({ key, to, n: mine.value.waits[key] })),
    { key: 'messages', to: '/workforce/messages?box=unread', n: mine.value.messages.unread }, { key: 'meetings', to: '/workforce/meetings', n: mine.value.meetings },
].filter(({ n }) => n > 0));
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.assistant')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <section v-if="mine && assistant === null" class="none">
        <h2>{{ word('none') }}</h2>
        <p>{{ word('noneBody') }}</p>
        <p>{{ word('noneThen') }}</p>
        <RefusalNote :reasons="asks.refusals.value" />
        <UiButton v-if="mine.may_ask_for_one" variant="primary" :loading="asks.busy.value" @click="ask">{{ word('ask') }}</UiButton>
      </section>
      <div v-else-if="mine" class="mine">
        <div class="mine__main">
          <div v-if="mine.context === null" class="mine__waits">
            <WhoLine :who="assistant" :size="44" />
            <StateMark v-if="assistant.state" of="deployment" :state="assistant.state" />
            <p>{{ word('notReady') }}</p>
          </div>
          <template v-else>
            <AlertBanner v-if="!mine.speaks_freely" tone="info" :body="word('records')" />
            <TalkWith :employee="numberOf(assistant.id)" alone />
          </template>
          <WorkforceRegion :title="word('allows')" :subtitle="word('allowsNote')" :is-empty="() => mine.offered.length === 0" :empty="word('nothingToAllow')">
            <form class="ticks" @submit.prevent="save">
              <TickList v-model="ticked" :legend="word('legend')" :options="ticks" />
              <div v-if="isChanged" class="ticks__change" role="status">
                <p v-if="given.length > 0">{{ word('gives', { names: formatList(given.map(called), locale) }) }}</p>
                <p v-if="taken.length > 0">{{ word('takes', { names: formatList(taken.map(called), locale) }) }}</p>
                <p v-for="line in cancels" :key="line"><strong>{{ isolateFigures(line) }}</strong></p>
              </div>
              <RefusalNote :reasons="saves.refusals.value" />
              <div class="ticks__do">
                <UiButton type="submit" variant="primary" :loading="saves.busy.value" :disabled="!isChanged">{{ word('save') }}</UiButton>
                <UiButton v-if="isChanged" variant="ghost" @click="ticked = [...held]">{{ word('undo') }}</UiButton>
                <span v-if="mine.allowed_at">{{ isolateFigures(word('since', { when: formatDateTime(mine.allowed_at, locale) })) }}</span>
              </div>
            </form>
          </WorkforceRegion>
        </div>
        <div class="mine__side">
          <WorkforceRegion :title="word('waits.title')" :is-empty="() => waits.length === 0" :empty="word('waits.none')">
            <ul class="mine__list"><li v-for="one in waits" :key="one.key"><OpenableName :to="one.to">{{ word(`waits.${one.key}`) }}</OpenableName><strong>{{ formatNumber(one.n, { locale }) }}</strong></li></ul>
          </WorkforceRegion>
          <WorkforceRegion :title="word('limits')"><ul class="mine__limits"><li v-for="one in mine.limits" :key="one.en">{{ saidIn(one, locale) }}</li></ul></WorkforceRegion>
        </div>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.none { display: grid; gap: var(--space-2); justify-items: start; max-width: 62ch; }
.none h2 { margin: 0; font-size: var(--type-3); font-weight: 500; }
.none p, .mine__waits p, .ticks__change p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text-muted); }
.mine, .mine__main, .mine__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-content: start; }
.mine__waits { display: grid; gap: var(--space-2); justify-items: start; padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.ticks { display: grid; gap: var(--space-3); }
.ticks__change { display: grid; gap: var(--space-1); padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border-radius: var(--radius-md); }
.ticks__change p { font-size: var(--type-1); color: var(--text); }
.ticks__do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.mine__list, .mine__limits { display: grid; margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.mine__list li { display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); min-height: 44px; border-block-end: 1px solid var(--border); }
.mine__list li:last-child { border-block-end: 0; }
.mine__limits { gap: var(--space-2); padding: var(--space-3) var(--space-4); color: var(--text-muted); }
@media (min-width: 1100px) { .mine { grid-template-columns: minmax(0, 1fr) minmax(260px, 320px); gap: var(--space-6); } }
</style>
