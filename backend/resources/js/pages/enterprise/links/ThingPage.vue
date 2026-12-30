<script setup>
/*
 * What one thing is made of, and whether that is right. Its records stand on one black piece, each with two circles that say how
 * surely it belongs, what it says of itself and by which rule it came; those that do not belong are ticked and split off there.
 * A question that is still open about it is answered beside it on lime; every decision stands under
 * it with the way back, or in its place where nothing is asked.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import DecisionsMade from '../../../components/enterprise/links/DecisionsMade.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import InHand from '../../../components/enterprise/links/InHand.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SaidValue from '../../../components/enterprise/links/SaidValue.vue';
import StatusChip from '../../../components/StatusChip.vue';
import Tile from '../../../components/layout/Tile.vue';
import Twins from '../../../components/marks/Twins.vue';
import UiButton from '../../../components/UiButton.vue';
import { asked, hueOfKind, nameOf, SURE } from '../../../lib/enterprise/things.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useThingActs } from '../../../composables/useThingActs.js';

const route = useRoute();
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.links.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const when = (moment) => formatDateTime(moment, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/things/${route.params.thing}`), { also: () => route.params.thing });
const thing = computed(() => answer.data.value?.data ?? null);
const mayDecide = computed(() => thing.value.joined_into === null && !thing.value.parts.some(({ hidden }) => hidden));
const maySplit = computed(() => mayDecide.value && thing.value.parts.length > 1);
const at = (path) => ({ path: `/enterprise/${path}`, query: route.query.entity ? { entity: route.query.entity } : {} });
const ticked = ref([]);
watch(thing, () => { ticked.value = []; });
const { dialog, split, join, undo, yes, no } = useThingActs(answer.load);
const first = computed(() => thing.value.questions[0] ?? null);
const others = computed(() => thing.value.questions.slice(1));
/** What a record says of itself beside its name, which is written over it. */
const beside = (part) => part.values.filter(({ value }) => String(value).trim().toLowerCase() !== String(nameOf(part, locale.value)).trim().toLowerCase());
</script>

<template>
  <EnterprisePage :title="thing ? say(thing.name) : word('pages.thing')" :subtitle="thing ? word('number', { number: thing.id }) : null">
    <template v-if="thing && mayDecide" #actions><UiButton size="sm" @click="join(thing)">{{ word('joinWith') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="8" page>
      <Gripping form="step" beside-first :wide="8" :rows="[320]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('parts')" :wide="12" :grips="grips">
            <p class="count"><FigureText :value="thing.parts.length" kind="count" /><span>{{ tn('enterprise.links.madeOfOne', thing.parts.length) }}</span></p>
            <p v-if="thing.joined_into" class="note">{{ word('joinedInto') }} <OpenableLink :to="at(`things/${thing.joined_into}`)">{{ word('openThat') }}</OpenableLink></p>
            <p v-else-if="!mayDecide" class="note">{{ word('mayNotDecide') }}</p>
            <ul class="parts">
              <li v-for="part in thing.parts" :key="part.id" :class="{ 'is-ticked': ticked.includes(part.id) }">
                <label v-if="maySplit" class="parts__tick"><input v-model="ticked" type="checkbox" :value="part.id"><span class="sr-only">{{ word('choose', { what: nameOf(part, locale) }) }}</span></label>
                <Twins :sure="part.sureness?.key" :size="32" :hue="hueOfKind(thing.kind)" :unknown="part.hidden" />
                <div class="parts__who">
                  <strong><bdi>{{ part.hidden ? word('hidden') : nameOf(part, locale) }}</bdi></strong>
                  <span><bdi>{{ say(part.origin) }}</bdi></span><span v-if="part.calls && part.name"><bdi>{{ say(part.calls) }}</bdi></span>
                  <OpenableLink v-if="part.link" :to="part.link">{{ word('openInOdoo') }}</OpenableLink>
                </div>
                <dl v-if="!part.hidden && beside(part).length > 0" class="parts__says"><div v-for="value in beside(part)" :key="value.key"><dt>{{ say(value.title) }}</dt><dd><SaidValue :value="value" /></dd></div></dl>
                <div class="parts__why">
                  <span>{{ say(part.rule.title) }}</span><span>{{ word('since', { at: when(part.since) }) }}</span>
                  <span v-if="part.sureness.key === 'certain'" class="sr-only">{{ say(part.sureness.title) }}</span><StatusChip v-else :label="say(part.sureness.title)" :tone="SURE[part.sureness.key]" />
                </div>
              </li>
            </ul>
            <div v-if="maySplit" class="split">
              <p>{{ word(ticked.length === thing.parts.length ? 'leaveOne' : 'partsHow') }}</p>
              <UiButton v-if="ticked.length > 0" size="sm" variant="primary" :disabled="ticked.length === thing.parts.length" @click="split(thing, ticked)">{{ word('splitThese') }}</UiButton>
            </div>
            <template v-if="thing.view" #foot><UiButton size="sm" :to="thing.view">{{ word('fromAllSides') }}</UiButton></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <InHand v-if="first" :match="first" :to="at(`matches/${first.id}`)" :title="word('stillAsked')" :is-waiting="ticked.length > 0" :grips="grips" @yes="yes(first)" @no="no(first)" />
          <DecisionsMade v-else :changes="thing.changes" :may-undo="mayDecide" :grips="grips" @undo="undo" />
        </template>
      </Gripping>

      <Tile v-if="others.length > 0" class="below" :title="word('alsoAsked')" :wide="12">
        <ul class="asked"><li v-for="one in others" :key="one.id"><Twins :sure="one.sureness.key" :size="22" :hue="hueOfKind(one.kind)" :against="one.against.length > 0" :unknown="one.worth?.state !== 'ok'" /><OpenableLink :to="at(`matches/${one.id}`)">{{ asked(one, t, locale) }}</OpenableLink><span>{{ say(one.rule.title) }}</span><StatusChip :label="say(one.sureness.title)" :tone="SURE[one.sureness.key]" /></li></ul>
      </Tile>
      <DecisionsMade v-if="first" class="below" :changes="thing.changes" :may-undo="mayDecide" @undo="undo" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count span:last-child { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.note, .split p { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.note a { color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; text-underline-offset: 3px; }
.parts, .asked { margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.parts li { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-4); padding-block: var(--space-4); border-block-start: 1px solid var(--line); }
.parts li.is-ticked { background: var(--up); border-radius: var(--corner-inner); }
.parts__tick { display: grid; place-items: center; inline-size: 40px; min-block-size: 40px; cursor: pointer; }
.parts__tick input { inline-size: 18px; block-size: 18px; accent-color: var(--lime-hue); }
.parts__who { flex: 2 1 160px; display: grid; min-inline-size: 0; }
.parts__who strong { font-size: var(--type-3); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.parts__who span, .parts__why, .parts__says dt { color: var(--text-2); overflow-wrap: anywhere; }
.parts__who a { justify-self: start; color: var(--text); text-decoration-line: underline; text-underline-offset: 3px; }
.parts__says { flex: 2 1 180px; display: grid; gap: var(--space-1); margin: 0; }
.parts__says div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.parts__says dd { margin: 0; font-weight: var(--weight-name); }
.parts__why { flex: 1 1 160px; display: grid; justify-items: start; }
.split { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); min-block-size: 40px; }
.split p { margin: 0; font-size: var(--type-1); }
.below { margin-block-start: var(--space-4); }
.asked li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.asked li:first-child { border-block-start: 0; }
.asked a { flex: 1 1 200px; color: inherit; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.asked span { color: var(--text-2); }
</style>
