<script setup>
/*
 * One proposal: whom it is about, or the empty place of somebody who is not there yet, how much speaks for it as a figure, the skills
 * it would bring, and beside the buttons how far it would work by itself, how much hangs on it and what it costs. What stands over its
 * kind already is not said again.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { whoIs } from '../../../lib/workforce/studio.js';

const props = defineProps({ one: { type: Object, required: true }, title: { type: String, required: true }, reasonsSaid: Boolean, costSaid: Boolean, /** The only one of its kind has the kind in its own title. */ alone: Boolean });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.proposals.${key}`, values);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const listed = (rows) => formatList(rows.map((it) => own(it)).filter(Boolean), locale.value);
const who = computed(() => props.one.employees ?? []);
const isOpenPlace = computed(() => props.one.kind.key === 'appoint');
const weight = computed(() => [props.one.level ? t(`workforce.parts.level.names.${props.one.level}`) : null, own(props.one.risk)].filter(Boolean));
</script>

<template>
  <article class="one" :class="{ 'one--alone': alone }">
    <div class="one__who">
      <span v-if="isOpenPlace || who.length === 0" class="one__place" aria-hidden="true" />
      <WhoFace v-for="it in who.slice(0, 3)" v-else :key="it.id" :who="whoIs(it)" :size="alone ? 64 : 52" />
      <div>
        <h4 v-if="alone || who.length !== 1">{{ title }}</h4>
        <h4 v-else><OpenableName :to="`/workforce/employees/${who[0].id}`"><bdi>{{ own(who[0]) }}</bdi></OpenableName></h4>
        <p v-if="who.length === 1 && !alone" class="one__quiet">{{ own(one.role) }}</p>
        <p v-else-if="one.role?.about && isOpenPlace" class="one__quiet">{{ own(one.role, 'about') }}</p>
      </div>
    </div>
    <div class="one__why">
      <p v-for="why in one.reasons" :key="why.key" :class="{ one__count: reasonsSaid }"><template v-if="reasonsSaid"><span class="big"><FigureText :value="why.count" kind="count" /></span><span>{{ listed(one.skills) }}</span></template><template v-else>{{ isolateFigures(own(why)) }} <small>{{ word('counted', { when: formatDate(why.as_of, locale) }) }}</small></template></p>
      <p v-if="one.skills.length > 0 && !reasonsSaid" class="one__skills"><span>{{ word('skills') }}</span> {{ listed(one.skills) }}</p>
    </div>
    <p v-if="weight.length > 0" class="one__weight"><span v-if="one.level" class="one__level" aria-hidden="true"><i v-for="n in 4" :key="n" :class="{ on: n <= one.level }" /></span><span v-for="line in weight" :key="line">{{ line }}</span></p>
    <dl v-if="!costSaid || one.instead.here.length > 0 || one.instead.shared.length > 0" class="one__facts">
      <div v-if="!costSaid"><dt>{{ word('cost') }}</dt><dd v-if="one.cost.state === 'estimated'">{{ word('usual') }} <MoneyText :value="one.cost.usual" :currency="one.cost.currency" />{{ locale === 'ar' ? '،' : ',' }} {{ word('most') }} <MoneyText :value="one.cost.most" :currency="one.cost.currency" /></dd><dd v-else>{{ own(one.cost, 'said') }}</dd></div>
      <div v-if="one.instead.here.length > 0"><dt>{{ word('here') }}</dt><dd><template v-for="(it, n) in one.instead.here" :key="it.id"><template v-if="n > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><OpenableName :to="`/workforce/employees/${it.id}`"><bdi>{{ own(it) }}</bdi></OpenableName></template></dd></div>
      <div v-if="one.instead.shared.length > 0"><dt>{{ word('shared') }}</dt><dd>{{ listed(one.instead.shared) }}</dd></div>
    </dl>
    <div class="one__acts"><slot /><template v-if="alone || who.length > 1"><OpenableLink v-for="it in who" :key="it.id" class="one__open" :to="`/workforce/employees/${it.id}`">{{ word('openWho', { name: asWritten(own(it)) }) }}</OpenableLink></template></div>
  </article>
</template>

<style scoped>
.one { display: grid; align-content: start; gap: var(--space-2) var(--space-5); line-height: var(--leading-body); padding-inline-start: var(--space-8); }
.one--alone { padding-inline-start: var(--space-8); }
.one :is(h4, p, dl, dd) { margin: 0; overflow-wrap: anywhere; }
.one__who { display: flex; align-items: center; gap: var(--space-4); margin-inline-start: calc(-1 * var(--space-8)); min-width: 0; }
.one--alone .one__who { margin-inline-start: calc(-1 * var(--space-8)); }
.one h4 { font-size: var(--type-2); font-weight: var(--weight-name); }
.one--alone h4 { font-size: var(--type-3); }
.one__quiet, .one__skills, .one__weight { font-size: var(--type-1); color: var(--text-2); }
/* Nobody stands there yet. */
.one__place { flex: none; inline-size: 52px; block-size: 52px; border-radius: 28%; background: repeating-linear-gradient(135deg, var(--hatch) 0 4px, transparent 4px 9px); }
.one--alone .one__place { inline-size: 64px; block-size: 64px; }
.one__why { display: grid; gap: var(--space-1); }
.one__count { display: flex; align-items: baseline; gap: var(--space-3); }
.one__count .big { flex: none; min-inline-size: 1.2ch; font-size: var(--figure-middle); line-height: var(--leading-tight); }
.one small { font-size: var(--type-0); color: var(--text-3); }
.one__skills > span { color: var(--text-3); }
.one__weight { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.one__level { display: inline-flex; gap: var(--space-1); }
.one__level i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px var(--border-strong); }
.one__level .on { background: var(--sky); box-shadow: none; }
.one__facts { display: grid; gap: var(--space-1); font-size: var(--type-1); }
.one__facts div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.one__facts dt { color: var(--text-3); }
.one__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.one__open { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
@container (max-width: 480px) { .one__acts { margin-inline-start: calc(-1 * var(--space-8)); } }
</style>
