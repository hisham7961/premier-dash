<script setup>
/*
 * What do the connectors we wrote ourselves bring, and does one of them wait for me?
 *
 * Those in force lead, each as one plug with a thread to every kind of data it reads. The version that waits for a second
 * person stands beside them with what it would read, its threads still broken; under it what somebody is writing.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import BeingWritten from '../../../components/enterprise/builder/BeingWritten.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Fan from '../../../components/marks/Fan.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { TONES } from '../../../lib/enterprise/builder.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.list.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = (names) => names[locale.value] ?? names.en;
const route = useRoute();
const router = useRouter();
const center = useEnterpriseApi();
const to = (path) => ({ path, query: route.query.entity ? { entity: route.query.entity } : {} });

const versions = useEnterpriseResource((ask) => ask('/builder/versions'));
const mayWrite = computed(() => versions.data.value?.meta.may_write === true);
const seesWriting = computed(() => versions.data.value?.meta.sees_writing === true);
const writing = useEnterpriseResource((ask) => ask('/builder/proposals'), { ready: () => seesWriting.value });

const mayApprove = useAuthStore().can('enterprise.approve_connectors');

const endsOf = (one) => one.datasets.map(({ key, label }) => ({ key, name: say(label) }));
const byWhom = (name, at) => (name ? word('writtenBy', { name: asWritten(name), day: formatDate(at, locale.value) }) : null);
const plug = (one) => ({
    key: one.id, name: nameOf(one.names), n: one.version, nth: word('version', { n: one.version }), to: to(`/enterprise/connectors/written/${one.id}`), ends: endsOf(one), because: one.because, by: byWhom(one.written_by, one.written_at),
    whose: one.is_own ? (one.shared_says ? say(one.shared_says) : one.is_shared ? word('shared') : null) : word('ofAnother'), isWrong: Boolean(one.is_own && one.shared_says), isMine: mayApprove && one.is_own && !one.may.includes('withdraw'),
});
const all = computed(() => versions.data.value?.data ?? []);
const waiting = computed(() => all.value.filter(({ state }) => state === 'waiting').map(plug).sort((one, other) => Number(other.isMine) - Number(one.isMine)));
/** What each of the others would read, why, by whom and whose it is. */
const toldOf = (one) => [one.because, inOneLine(one.ends.map(({ name }) => name), locale.value), one.by, one.whose].filter(Boolean);
/** Whoever wrote it may take it back and not decide on it. */
const isYours = computed(() => waiting.value[0]?.isMine === true);
const inForce = computed(() => all.value.filter(({ state }) => state === 'in_force').map(plug));
const earlier = computed(() => all.value.filter(({ state }) => !['waiting', 'in_force'].includes(state)).map((one) => {
    const its = plug(one);

    return { key: its.key, name: word('versionOf', { name: its.name, n: one.version }), to: its.to, state: say(one.state_label), tone: TONES[one.state] ?? 'neutral', about: [inOneLine(its.ends.map(({ name }) => name), locale.value), its.by, its.whose ? { text: its.whose, tone: its.isWrong ? 'warning' : undefined } : null], quote: its.because };
}));
const proposals = computed(() => (writing.data.value?.data ?? []).map((one) => ({
    key: one.id, name: nameOf(one.names), to: to(`/enterprise/connectors/writing/${one.id}`), state: one.state === 'open' ? null : say(one.state_label), waits: one.waiting > 0 ? tn('enterprise.builder.list.linesWait', one.waiting) : null,
    about: [inOneLine([say(one.came_from), one.follows ? word('follows', { n: one.follows }) : null], locale.value), byWhom(one.by, one.changed_at)].filter(Boolean),
})));
/** Nothing was ever written, and that is known of what is being written too where the reader sees it. */
const isFirst = computed(() => all.value.length === 0 && proposals.value.length === 0 && (!seesWriting.value || writing.data.value !== null));
const isWaiting = computed(() => waiting.value.length > 0);
const showsWriting = computed(() => seesWriting.value && (proposals.value.length > 0 || writing.data.value === null));
/** With none in force yet, what is being written is what the page has to tell. */
const paperLeads = computed(() => inForce.value.length === 0 && proposals.value.length > 0);

const dialog = useDialog(({ data }) => router.push(to(`/enterprise/connectors/writing/${data.id}`)));
const begin = () => dialog.ask(async () => {
    const { data: { contracts } } = await center.get('/builder/beginnings');

    return {
        title: word('begin'), action: word('beginAction'), body: word('beginMeans'), said: null,
        fields: [
            { key: 'en', type: 'text', label: word('nameEn'), required: true }, { key: 'ar', type: 'text', label: word('nameAr'), required: true },
            { key: 'name', type: 'text', label: word('short'), hint: word('shortHint'), required: true },
            { key: 'contract', type: 'choice', label: word('contract'), hint: word('contractHint'), options: contracts.map((one) => ({ value: one.key, label: `${nameOf(one.names)} (${one.contract})` })) },
        ],
        send: ({ en, ar, ...rest }) => center.post('/builder/proposals', { ...rest, names: { en, ar } }),
    };
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.builder.pages.connectors')" :subtitle="word('says')">
    <template v-if="mayWrite" #actions><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="begin">{{ word('begin') }}</UiButton></template>
    <ResourceState :resource="versions" :rows="4" page>
      <NothingYet v-if="isFirst" :text="word('never')" :means="mayWrite ? word('says') : `${word('says')} ${word('whoBegins')}`" />
      <Gripping v-else form="step" stacked :beside-first="isYours" :wide="7" :rows="[200, 160]">
        <template #lead="{ grips }">
          <BeingWritten v-if="paperLeads" rank="lead" :resource="writing" :papers="proposals" :note="word('noneInForce')" :grips="grips" />
          <Tile v-else rank="lead" :title="word('inForce')" :wide="12" :grips="grips">
            <p v-if="inForce.length === 0" class="none">{{ word('noneInForce') }}</p>
            <ul v-else class="plugs">
              <li v-for="one in inForce" :key="one.key" class="plug">
                <div class="plug__name">
                  <h3><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink></h3>
                  <p v-if="one.because" class="plug__why"><bdi dir="auto"><q>{{ one.because }}</q></bdi></p>
                  <p class="quiet">{{ isolateFigures(one.nth) }}<template v-if="one.by"><br>{{ isolateFigures(one.by) }}</template></p>
                  <p v-if="one.whose" :class="one.isWrong ? 'wrong' : 'quiet'">{{ one.whose }}</p>
                </div>
                <Fan :ends="one.ends" hue="teal" />
              </li>
            </ul>
          </Tile>
        </template>
        <template v-if="isWaiting || (showsWriting && !paperLeads)" #beside="{ grips }">
          <Tile v-if="isWaiting" v-bind="onSignal(isYours)" :title="word(isYours ? 'waitsForYou' : 'waiting')" :wide="12" :grips="grips">
            <h3 class="first"><bdi>{{ waiting[0].name }}</bdi></h3>
            <p class="says"><bdi v-if="waiting[0].because" dir="auto"><q>{{ waiting[0].because }}</q></bdi></p>
            <p class="says">{{ isolateFigures(waiting[0].nth) }}<template v-if="waiting[0].by"><br>{{ isolateFigures(waiting[0].by) }}</template></p>
            <p v-if="waiting[0].whose" :class="waiting[0].isWrong ? 'wrong' : 'says'">{{ waiting[0].whose }}</p>
            <Fan class="first__fan" :ends="waiting[0].ends" look="waits" />
            <p class="says">{{ word('waitingSays') }}</p>
            <div class="acts"><UiButton variant="primary" :to="waiting[0].to">{{ word('readFirst') }}</UiButton><ApprovalsLink /></div>
            <div v-if="waiting.length > 1" class="also"><h4>{{ word('alsoWait') }}</h4><ul><li v-for="one in waiting.slice(1)" :key="one.key"><OpenableLink :to="one.to"><bdi>{{ word('versionOf', { name: one.name, n: one.n }) }}</bdi></OpenableLink><p v-for="line in toldOf(one)" :key="line" class="says"><bdi dir="auto">{{ isolateFigures(line) }}</bdi></p></li></ul></div>
          </Tile>
          <BeingWritten v-else :resource="writing" :papers="proposals" :grips="grips" />
        </template>
        <BeingWritten v-if="isWaiting && showsWriting && !paperLeads" :resource="writing" :papers="proposals" />
      </Gripping>
      <FoldedPart v-if="earlier.length > 0" :label="tn('enterprise.builder.list.earlier', earlier.length)"><RowList :rows="earlier" /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.none { margin: 0; max-inline-size: 34ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
/* The plugs share the height of the piece, and the threads of each open over its own part of it. */
.plugs { display: grid; flex: 1; grid-auto-rows: 1fr; gap: var(--space-7); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.plug { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); gap: var(--space-4); }
.plug__name { display: grid; align-content: center; gap: var(--space-2); }
.plug h3, .first { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.plug__why, .says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.plug__why { color: var(--text-2); }
.quiet, .wrong { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.wrong { font-weight: var(--weight-name); color: var(--amber-ink); }
.says { margin-block-start: var(--space-2); }
.says:empty { display: none; }
.first__fan { margin-block: var(--space-4) var(--space-2); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-4); }
.acts > a:last-child { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.also { margin-block-start: var(--space-5); font-size: var(--type-1); }
.also h4 { margin: 0 0 var(--space-2); font-size: var(--type-1); }
.also ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
@media (max-width: 620px) { .plug { grid-template-columns: minmax(0, 1fr); } .plugs { gap: var(--space-6); } }
</style>
