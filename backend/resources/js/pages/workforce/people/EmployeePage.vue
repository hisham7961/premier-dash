<script setup>
/*
 * One AI employee in this office: who it is and for whom, what it does now, what it may do, what it learned and how it
 * fared, and everything that was done to it. The acts are those the server offers, and each says first what it changes.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EmployeeHead from '../../../components/workforce/people/EmployeeHead.vue';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MoveDialog from '../../../components/workforce/shared/MoveDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { EMPLOYEE_PARTS } from '../../../lib/workforce/employeeParts.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { usePeopleActs } from '../../../composables/usePeopleActs.js';
import { useStaffActs } from '../../../composables/useStaffActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const [route, router, auth] = [useRoute(), useRouter(), useAuthStore()];
const id = Number(route.params.deployment);
const word = (key) => t(`workforce.people.employee.${key}`);

const read = useWorkforceResource((ask) => ask(`/deployments/${id}`));
const one = computed(() => read.data.value?.data ?? null);
const { acts, act, name, dialog, moving, moved } = useStaffActs(one, () => read.load());

/** Talking takes a permission of its own, and an assistant answers its own person alone, on their page of it. */
const mayTalk = auth.can('workforce.use_ai');
const offered = computed(() => Object.keys(EMPLOYEE_PARTS).filter((key) => key !== 'talk' || (mayTalk && one.value?.state !== 'retired' && !one.value?.assistant_of)));
const tabs = computed(() => offered.value.map((value) => ({ value, label: word(`part.${value}`) })));
const tab = computed(() => (offered.value.includes(route.query.part) ? route.query.part : 'now'));
const go = (part) => router.replace({ query: { ...route.query, part: part === 'now' ? undefined : part } });
const parts = computed(() => EMPLOYEE_PARTS[tab.value]);
const given = (part) => part.with?.(one.value) ?? { one: one.value };

const isGiving = ref(false);
const opens = useOpenable();
const toLook = computed(() => (one.value ? opens(`/workforce/employees/${one.value.id}/look`) : null));
const mayGive = computed(() => one.value !== null && one.value.state !== 'retired' && auth.can('workforce.assign'));

/** An advice leads here to the act it means: its form opens with what it says, and the act is the reader's as ever. */
const advised = useAdvice();
const carried = async () => { await advised.done(); read.load(); };
const hands = usePeopleActs(carried);
const stop = watch(one, async (is) => {
    if (is === null) return;
    stop();
    const asked = route.query.act;
    if (advised.key === null) return;
    await advised.begin(({ filled }) => {
        if (asked === 'hand_over' && mayGive.value) hands.handOver(`/deployments/${id}`, { ...is, id: `d${id}` }, { in_hand: 1, answered_for: 0, to_review: 0 }, { ...filled, because: advised.reasons() });
        else if (acts.value.includes(asked)) act(asked);
    });
    advised.leave();
}, { flush: 'post' });
const done = async () => { await advised.done(); moved(); };
</script>

<template>
  <WorkforcePage v-if="one" :title="inLocale(one, 'name', locale)">
    <template #actions>
      <UiButton v-if="toLook" variant="ghost" @click="router.push(toLook)">{{ t('workforce.arrange.look.change') }}</UiButton>
      <UiButton v-if="mayGive" variant="primary" @click="isGiving = true">{{ word('give') }}</UiButton>
    </template>
    <EmployeeHead :key="one.lock_version" :one="one">
      <template v-if="acts.length > 0" #acts>
        <div class="acts" role="group" :aria-label="word('more')"><UiButton v-for="key in acts" :key="key" size="sm" :variant="key === 'retired' ? 'danger-quiet' : 'secondary'" @click="act(key)">{{ name(key) }}</UiButton></div>
      </template>
    </EmployeeHead>
    <SegmentedTabs class="which" :model-value="tab" :options="tabs" :aria-label="word('parts')" @update:model-value="go" />
    <!-- What was done may have changed any of it, so the parts are read again with the employee. -->
    <div :key="`${tab}-${one.lock_version}`" class="parts" :class="{ 'parts--two': parts.some(({ side }) => side) }">
      <div v-for="side in [false, true]" v-show="parts.some((part) => Boolean(part.side) === side)" :key="String(side)" class="parts__column">
        <component :is="part.component" v-for="part in parts.filter((other) => Boolean(other.side) === side)" :key="part.id" v-bind="given(part)" />
      </div>
    </div>
    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="hands.dialog" />
    <GiveWork v-if="isGiving" :to="`d${id}`" @close="isGiving = false" />
    <MoveDialog v-if="moving" :deployment="id" :to="moving" :who="one" :given="advised.advice.value?.filled ?? {}" :because="advised.reasons()" @close="moving = null; advised.advice.value = null" @done="done" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.people.pages.employee')"><RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" /></WorkforcePage>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.parts { display: grid; gap: var(--space-2); align-items: start; }
.parts--two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.parts__column { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.which { margin-block: var(--space-4) var(--space-2); }
@media (max-width: 1000px) { .parts--two { grid-template-columns: minmax(0, 1fr); } }
</style>
