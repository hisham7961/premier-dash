<script setup>
/* The plans of a company for the day something is gone, and the way to write one. */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { named } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanForm } from '../../../components/enterprise/keep/usePlanForm.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => formatDate(on, locale.value);
const { span } = useSpans();
const { scope } = useEnterpriseView();
const route = useRoute();
const router = useRouter();
const told = useEnterpriseResource((ask) => ask('/continuity/plans'));
const things = useEnterpriseResource((ask) => ask('/continuity/things'));
const plans = computed(() => told.data.value?.data ?? []);
const mayKeep = computed(() => told.data.value?.meta.may_keep === true);
const choices = computed(() => (things.data.value?.data.things ?? []).filter(({ state }) => state === 'stands').map((one) => ({ value: one.id, label: say(one.name) })));
const TONES = { tried: 'positive', never_tried: 'warning', due: 'danger', not_agreed: 'warning' };
const rows = computed(() => plans.value.map((one) => ({
    key: one.id, name: one.name, to: { path: `/enterprise/excellence/plans/${one.id}`, query: { entity: scope.value?.id } }, state: say(one.state_title), tone: TONES[one.state] ?? 'neutral',
    about: [
        word('forWhat', { what: named(say(one.for)) }), one.owner ? word('ownedBy', { name: one.owner }) : null,
        one.version ? word('aims', { back: span(one.back_within_minutes), loses: span(one.loses_at_most_minutes) }) : null,
        one.last_tried ? word('lastTried', { day: day(one.last_tried), how: say(one.last_outcome) }) : one.version ? word('neverTried') : null,
        one.review_on ? { text: word('reviewLine', { day: day(one.review_on) }), tone: one.is_due ? 'danger' : null } : null,
        one.waits ? word('waits') : one.has_draft ? word('hasDraft') : null,
    ],
})));

const dialog = useDialog(() => told.load());
const { begin } = usePlanForm(dialog);
const write = (thing = null) => begin(choices.value, thing, ({ data }) => router.push({ path: `/enterprise/excellence/plans/${data.id}`, query: { entity: scope.value?.id } }));

// Whoever came from a thing without a plan came to write one.
const stop = watch([choices, mayKeep], () => {
    const thing = Number(route.query.thing);
    if (!thing || !mayKeep.value || choices.value.length === 0) return;
    queueMicrotask(() => stop());
    if (choices.value.some(({ value }) => value === thing)) write(thing);
}, { immediate: true });
</script>

<template>
  <EnterprisePage :title="t('enterprise.keep.pages.plans')" :subtitle="word('plansSay')">
    <template v-if="mayKeep && choices.length > 0" #actions><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="write()">{{ word('writePlan') }}</UiButton></template>
    <ResourceState :resource="told" :rows="5">
      <NothingYet v-if="rows.length === 0" :text="word(choices.length > 0 ? 'noPlans' : 'noPlansNoThings')">
        <OpenableLink v-if="choices.length === 0" :to="{ path: '/enterprise/excellence/hangs-on', query: { entity: scope?.id } }">{{ t('enterprise.keep.pages.hangsOn') }}</OpenableLink>
      </NothingYet>
      <RowList v-else :rows="rows" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
