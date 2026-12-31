<script setup>
/*
 * One possible partner: how many of the points that make it one to rely on are settled, and the next that is asked; how far it would do; what
 * it could be for the company and what speaks against it. What only a paper can prove is open until there is one, and again once it has run out.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BroughtPapers from '../../../components/strategy/know/BroughtPapers.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PartnerFit from '../../../components/strategy/markets/PartnerFit.vue';
import PartnerNext from '../../../components/strategy/markets/PartnerNext.vue';
import PartnerPoints from '../../../components/strategy/markets/PartnerPoints.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { decisionBody, decisionsOn, isStillMeant, rolesOf } from '../../../lib/strategy/partners.js';
import { formatDate, formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, webAddress } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { shortAddress } from '../../../lib/strategy/know.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const id = computed((before) => route.params.party ?? before);
const partner = useStrategyResource((ask) => ask(`/partners/${id.value}`), { also: () => id.value });
const dialog = useDialog(() => partner.load());

const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
const one = computed(() => partner.data.value?.data ?? null);
const name = computed(() => (one.value ? inLocale(one.value, 'name', locale.value) : null));
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));
const areReady = computed(() => choices.resource.data.value !== null);
const roles = computed(() => rolesOf(one.value));
/** Several roles for the same reason are said with it once. */
const reasons = computed(() => [...Map.groupBy(roles.value, ({ why }) => sentencesOf(why ?? [], locale.value).join('|')).entries()].map(([key, alike]) => ({ key, name: formatList(alike.map((role) => labelOf(role, locale.value)), locale.value), why: alike[0].why })));
const written = (list) => (list.length > 0 ? formatList(list.map(asWritten), locale.value) : null);

/** What decides whether it would do: said whether it is known or not. */
const does = computed(() => [
    { key: 'places', label: t('strategy.markets.form.worksIn'), value: one.value.markets.length > 0 ? formatList(one.value.markets.map((place) => inLocale(place, 'name', locale.value)), locale.value) : t('strategy.parts.notKnown'), sentence: true },
    { key: 'handles', label: t('strategy.markets.form.handles'), value: written(one.value.handles) ?? t('strategy.parts.notKnown'), sentence: true },
    { key: 'channels', label: t('strategy.markets.form.channels'), value: written(one.value.channels), sentence: true },
    { key: 'capacity', label: t('strategy.markets.form.capacity'), value: one.value.capacity },
    { key: 'note', label: t('strategy.markets.form.note'), value: one.value.note },
]);
const facts = computed(() => [
    { key: 'other', label: word('otherName'), lang: locale.value === 'ar' ? 'en' : 'ar', value: locale.value === 'ar' ? (one.value.name_ar ? one.value.name : null) : one.value.name_ar },
    ...(one.value.also_said ?? []).filter((other) => other.note || other.contact || other.capacity).map((other, at) => ({
        key: `alsoSaid${at}`, label: word('alsoWritten'), value: other.note ?? other.contact?.value ?? other.capacity,
        note: word('answeredBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }),
    })),
    { key: 'decided', label: t('strategy.markets.gap.decided'), value: one.value.decided_by && isStillMeant(one.value) ? formatFacts([asWritten(one.value.decided_by), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, note: one.value.decided_because, sentence: true },
].filter(({ value }) => value));

/** What has run out is asked before what nobody has answered yet. */
const next = computed(() => one.value.checks.find((check) => check.has_run_out) ?? one.value.checks.find((check) => check.answer.value === 'unknown') ?? null);
const waits = computed(() => one.value.state.value !== 'confirmed' || next.value !== null);
/** What is the step of the page stands beside the lead; the others stay at its head. */
const acts = computed(() => (!mayJudge.value || one.value.state.value === 'suggested' ? [] : decisionsOn(one.value, { t, locale: locale.value }).filter(({ key }) => key !== 'confirm')));
const act = (key, body) => center.post(`/partners/${id.value}/decision`, decisionBody(key, body));
const describe = () => dialog.ask(forms.describePartner(one.value, (body) => center.patch(`/partners/${id.value}`, body)));
const settle = (check) => dialog.ask(forms.answerCheck(check, (body) => center.put(`/partners/${id.value}/checks/${check.point}`, body), name.value));
</script>

<template>
  <RecordState page :resource="partner" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[230, 200]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="name" :subtitle="[formatList(roles.map((role) => labelOf(role, locale)), locale), labelOf(one.state, locale), one.is_a_competitor_too ? t('strategy.markets.partners.competitorToo') : null].filter(Boolean)">
      <template v-if="mayJudge" #actions>
        <DecisionBar :acts="acts" :act="act" @done="partner.load()" />
        <UiButton size="sm" :disabled="!areReady" @click="describe">{{ word('describe') }}</UiButton>
      </template>

      <Gripping form="step" stacked :wide="8" :rows="[230, 200]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('checks')" :wide="12" :grips="grips"><PartnerPoints :checks="one.checks" :may-answer="mayJudge" :is-ready="areReady" @answer="settle" /></Tile>
        </template>
        <template v-if="waits" #beside="{ grips }"><PartnerNext :partner="one" :point="next" :act="act" :may-judge="mayJudge" :is-ready="areReady" :grips="grips" @answer="settle" @done="partner.load()" /></template>
        <Tile v-if="one.fit" :title="word('fit')" :wide="12"><PartnerFit :name="name" :fit="one.fit" :confidence="one.confidence" /></Tile>
      </Gripping>

      <div class="two">
        <CenterRegion :title="word('found')">
          <div class="found">
            <SaidLines v-for="role in reasons" :key="role.key" :title="role.name" :said="role.why" />
            <FactList class="found__does" :facts="does" />
          </div>
        </CenterRegion>
        <div class="two__part">
          <CenterRegion :title="t('strategy.markets.form.risks')">
            <SaidLines v-if="one.risks.length > 0" class="risks" :said="one.risks" />
            <p v-else class="note">{{ word('noRisks') }}</p>
          </CenterRegion>
          <CenterRegion :title="word('contact')" :subtitle="word('contactNote')">
            <dl v-if="one.contact || one.address" class="contact">
              <div v-if="one.address"><dt>{{ t('strategy.markets.form.site') }}</dt><dd><a v-if="webAddress(one.address)" :href="one.address" target="_blank" rel="noopener noreferrer nofollow"><bdi>{{ shortAddress(one.address) }}</bdi></a><bdi v-else>{{ one.address }}</bdi></dd></div>
              <div v-if="one.contact"><dt>{{ labelOf(one.contact.kind, locale) }}</dt><dd><bdi>{{ webAddress(one.contact.value) ? shortAddress(one.contact.value) : one.contact.value }}</bdi><small>{{ isolateFigures(word('contactSeen', { page: asWritten(shortAddress(one.contact.page)), day: formatDate(one.contact.seen_on, locale) })) }}</small></dd></div>
            </dl>
            <p v-else class="note">{{ word('noContact') }}</p>
          </CenterRegion>
        </div>
      </div>
      <BroughtPapers v-if="mayJudge" :note="word('papers')" :opens="false" />
      <FoldedPart v-if="facts.length > 0" :label="word('about')" :says="facts.map(({ label }) => label).filter((label, at, all) => all.indexOf(label) === at).join(locale === 'ar' ? '، ' : ', ')"><FactList :facts="facts" /></FoldedPart>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.two, .two__part { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); }
.found { display: grid; gap: var(--space-4); }
.found__does { padding-block-start: var(--space-4); border-block-start: 1px solid var(--edge); }
.risks { font-size: var(--type-3); font-weight: var(--weight-name); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.contact { display: grid; gap: var(--space-3); margin: 0; }
.contact div { display: grid; gap: var(--space-1); }
.contact dt { font-size: var(--type-1); color: var(--text-3); }
.contact dd { display: grid; justify-items: start; gap: var(--space-1); margin: 0; font-size: var(--type-2); overflow-wrap: anywhere; }
.contact small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.contact a { color: var(--text); text-decoration-line: underline; }
@media (min-width: 1100px) { .two { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); } }
</style>
