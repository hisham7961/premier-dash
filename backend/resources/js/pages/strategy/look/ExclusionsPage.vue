<script setup>
/*
 * What research never opens and never suggests, by kind, each with the reason of whoever left it out; what the profile leaves out is changed there.
 * Another one is left out at the signal.
 */
import { computed } from 'vue';
import FirstFew from '../../../components/FirstFew.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HeldOut from '../../../components/strategy/look/HeldOut.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Passing from '../../../components/marks/Passing.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TheRest from '../../../components/strategy/TheRest.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { optionsFrom } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useTheRest } from '../../../composables/useTheRest.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.look.exclusions.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const left = useStrategyResource((ask) => ask('/exclusions'));
const answer = computed(() => left.data.value?.data ?? null);
const all = computed(() => (answer.value ? [...answer.value.in_force, ...answer.value.lifted] : []));
const rest = useTheRest(() => all.value, async (page) => { const { data } = await center.get('/exclusions', { page }); return [...data.in_force, ...data.lifted]; }, (one) => one.id ?? one.key);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const dialog = useDialog(() => left.load());
const add = () => dialog.ask({
    title: word('add'), body: word('addNote'), action: word('leaveOut'), said: word('isLeftOut'), send: (body) => center.post('/exclusions', body),
    fields: [
        { key: 'kind', type: 'choice', label: t('strategy.look.kind'), required: true, options: optionsFrom(answer.value.kinds, locale.value) },
        { key: 'name', type: 'text', label: word('name'), hint: word('nameHint'), required: true },
        { key: 'because', type: 'long', label: word('because'), required: true },
    ],
});
async function lift(row) {
    if (!await run(() => center.post(`/exclusions/${row.id}/lift`, {}))) return;
    useUiStore().toast(word('lifted', { name: row.name }), 'success');
    await left.load();
}

const rows = computed(() => rest.rows.value.filter((one) => !one.lifted_at).map((one) => ({
    ...one, id: one.id ?? one.key, own: one.from === 'research', kind: one.kind, isQuoted: Boolean(one.because), because: one.because ?? word('ofTheProfile'),
    line: one.added_by ? word('byOn', { name: asWritten(one.added_by.name), day: day(one.added_on) }) : day(one.added_on),
})));
const kindsOf = (some) => {
    const kinds = new Map();
    for (const row of some) kinds.set(row.kind.code, { key: row.kind.code, name: said(row.kind, locale.value), rows: [...(kinds.get(row.kind.code)?.rows ?? []), row] });

    return [...kinds.values()];
};
const counted = computed(() => kindsOf(rows.value).map(({ key, name, rows: some }) => ({ key, name, count: formatNumber(some.length, { locale: locale.value }) })));
/** How many hold now, the profile's own with them: the server counts only those that were left out here. */
const held = computed(() => rows.value.filter(({ own }) => !own).length + (left.data.value?.meta?.in_force ?? rows.value.filter(({ own }) => own).length));
const lifted = computed(() => rest.rows.value.filter((one) => one.lifted_at).map((one) => ({
    key: one.id, name: one.name, about: [[said(one.kind, locale.value), one.because].filter(Boolean).join('. '), one.lifted_by ? word('liftedBy', { name: one.lifted_by.name, day: day(one.lifted_at) }) : word('liftedOn', { day: day(one.lifted_at) })],
})));
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.exclusions')" :subtitle="word('subtitle')">
    <RefusalNote :reasons="refusals" />
    <ResourceState :resource="left" :rows="6">
      <NothingYet v-if="rows.length === 0" shape="cards" :text="word('none')" :means="word('noneNote')"><UiButton v-if="mayWatch" :disabled="answer === null" @click="add">{{ word('add') }}</UiButton></NothingYet>
      <Gripping v-else form="step" :rows="[176, 150]" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('title')" :wide="12" :grips="grips">
            <FirstFew v-slot="{ rows: some }" :rows="rows" :most="12">
              <HeldOut :kinds="kindsOf(some)">
                <template v-if="mayWatch" #acts="{ row }"><UiButton v-if="row.own" size="sm" :disabled="busy" @click="lift(row)">{{ word('lift') }}</UiButton><OpenableLink v-else class="way" to="/strategy/knowledge">{{ word('toProfile') }}</OpenableLink></template>
              </HeldOut>
            </FirstFew>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="mayWatch ? 'signal' : null" :title="word('what')" :wide="12" :grips="grips"><p class="note">{{ word('addNote') }}</p><Passing class="ends" :kinds="[{ key: 'held', hue: 'graphite', count: held, look: 'cut' }]" /><div v-if="mayWatch"><UiButton variant="primary" :disabled="answer === null" @click="add">{{ word('add') }}</UiButton></div></Tile>
        </template>
        <!-- How many of each kind there are is seen as long as they are few. -->
        <template v-if="rows.length > 8" #default><Tile :title="word('holds')" hue="petrol" :wide="12"><div class="held"><b class="num">{{ formatNumber(held, { locale }) }}</b><ul><li v-for="one in counted" :key="one.key">{{ isolateFigures(t('strategy.look.run.each', { what: one.name, n: one.count })) }}</li></ul></div></Tile></template>
      </Gripping>
    </ResourceState>
    <FoldedPart v-if="answer && lifted.length > 0" :label="word('liftedOnes', { n: formatNumber(left.data.value.meta?.lifted ?? lifted.length, { locale }) })"><RowList bare :rows="lifted" /></FoldedPart>
    <TheRest v-if="answer" :shown="rest.rows.value.filter(({ id }) => id !== null).length" :total="left.data.value.meta?.total ?? 0" :next="rest.next" />
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.note { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
/* What is left out ends before the gate, a thread for each: in the ink of the block it is drawn on. */
.ends { margin-block: auto; }
.ends :deep(g) { --hue: var(--on, var(--text)); }
.held { display: flex; align-items: flex-end; justify-content: space-between; gap: var(--space-4); margin-block-start: auto; }
.held b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.held ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); text-align: end; }
</style>
