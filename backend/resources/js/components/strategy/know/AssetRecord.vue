<script setup>
/*
 * One address, account, name or word: whose it is and by whose word, where it belongs, how often it is
 * read and how that went, and what became of it.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenedRecord from './OpenedRecord.vue';
import PageSection from '../../PageSection.vue';
import RecordHead from './RecordHead.vue';
import RecordSides from './RecordSides.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { registerActs, useRegisterForms } from '../../../composables/useRegisterForms.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { shortAddress } from '../../../lib/strategy/know.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
defineEmits(['back']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const forms = useRegisterForms(know);
const asset = useStrategyResource((ask) => ask(`/assets/${props.id}`), { also: () => props.id });
const dialog = useDialog(() => asset.load());
const word = (key, more) => t(`strategy.know.assets.${key}`, more);

const one = computed(() => asset.data.value?.data ?? null);
const isWord = computed(() => ['alias', 'keyword'].includes(one.value?.kind));
const acts = computed(() => (know.may.value.assets ? [
    ...registerActs(one.value.state, t),
    ...(one.value.state === 'confirmed' && !isWord.value ? [{ key: 'look', label: word('lookNow'), said: word('lookStarted') }] : []),
] : []));
const act = (key, body) => (key === 'look' ? api.post(`/assets/${props.id}/look`, {}) : api.post('/assets/decisions', { what: key, ids: [props.id], ...(body.reason ? { because: body.reason } : {}) }));
const by = (person, at) => (person || at ? formatFacts([person ? asWritten(person.name) : null, at ? formatDateTime(at, locale.value) : null], locale.value) : null);

const belongs = computed(() => [
    { key: 'name', label: word('called'), value: one.value.address ? inLocale(one.value, 'name', locale.value) : null },
    { key: 'brand', label: word('groups.brand'), value: one.value.brand ? inLocale(one.value.brand, 'name', locale.value) : null, to: one.value.brand ? `/strategy/brands/${one.value.brand.id}` : null },
    { key: 'activity', label: word('groups.activity'), value: know.nameOf('activities', one.value.activity) },
    { key: 'country', label: word('groups.country'), value: one.value.country ? countryName(one.value.country, locale.value) : null },
    { key: 'language', label: word('groups.language'), value: one.value.language ? languageName(one.value.language, locale.value) : null },
    { key: 'audience', label: word('groups.audience'), value: know.nameOf('audiences', one.value.audience) },
    { key: 'public', label: t('strategy.know.fact.public'), value: t(`strategy.know.fact.${one.value.is_public ? 'isPublic' : 'isNotPublic'}`), sentence: true },
    { key: 'origin', label: t('strategy.know.fact.origin'), value: know.nameOf('origins', one.value.origin) },
    { key: 'by', label: t('strategy.know.fact.statedBy'), value: one.value.stated_by?.name },
    { key: 'decided', label: t('strategy.know.fact.decided'), value: by(one.value.decided_by, one.value.decided_at), sentence: true },
    { key: 'because', label: t('strategy.know.fact.because'), value: one.value.because },
    { key: 'note', label: t('strategy.know.form.note'), value: one.value.note },
]);
/** What else shows that it is ours, with the day it was last seen. */
const shownBy = computed(() => one.value.supported_by.map((by) => (by.on ? word('seenOn', { said: sentenceOf(by, locale.value), day: formatDate(by.on, locale.value) }) : sentenceOf(by, locale.value))));
const looks = computed(() => [
    { key: 'every', label: word('every'), value: know.nameOf('how_often', one.value.looked_every) },
    { key: 'last', label: word('last'), value: one.value.looked_at ? formatDateTime(one.value.looked_at, locale.value) : word('neverLooked'), sentence: true },
]);
const lookNow = computed(() => (['read', 'unchanged'].includes(one.value.look_state) ? 'read' : one.value.look_state ? 'gone' : 'never'));
</script>

<template>
  <OpenedRecord :resource="asset" :back="word('back')" @back="$emit('back')">
    <template v-if="one">
      <RecordSides :evidence="one.evidence" :history="one.history">
        <RecordHead :name="one.address ? shortAddress(one.address) : inLocale(one, 'name', locale)" :about="know.nameOf('asset_kinds', one.kind)" :state="one.state" :state-name="know.nameOf('states', one.state)" :why="one.why">
          <template #chips><span v-if="!isWord">{{ know.nameOf('asset_roles', one.role) }}</span><a v-if="one.address" class="way" :href="one.address" target="_blank" rel="noopener noreferrer">{{ word('open') }}</a></template>
          <template v-if="!isWord" #draw><p class="says">{{ word(one.role === 'reseller' ? 'whoseReseller' : one.is_supported ? 'whoseSupported' : 'whoseWord') }}</p><SaidLines :said="shownBy" /></template>
          <div class="acts">
            <UiButton v-if="know.may.value.assets" class="acts__first" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.changeAsset(one))">{{ t('strategy.know.record.change') }}</UiButton>
            <DecisionBar :acts="acts" :act="act" :about="one.address ? shortAddress(one.address) : inLocale(one, 'name', locale)" @done="asset.load()" />
          </div>
        </RecordHead>
        <PageSection :title="word('belongs')"><FactList :facts="belongs" /></PageSection>
        <template v-if="!isWord" #beside>
          <Tile :title="word('look')" :wide="12"><p class="look" :class="`is-${lookNow}`"><i aria-hidden="true" /><b>{{ know.nameOf('look_states', one.look_state) ?? word('neverLooked') }}</b></p><FactList :facts="looks" /><template #foot><p class="says">{{ word('noPassword') }}</p></template></Tile>
        </template>
      </RecordSides>
    </template>
    <LegalDialog :dialog="dialog" />
  </OpenedRecord>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); }
@media (pointer: coarse) { .acts__first { min-height: 44px; } }
.way { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration-line: underline; }
.says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.look { display: flex; align-items: center; gap: var(--space-3); margin: 0 0 var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); }
.look b { font-weight: var(--weight-name); }
.look i { flex: none; inline-size: 40px; block-size: 40px; border-radius: 50%; background: repeating-linear-gradient(135deg, var(--text-3) 0 2px, transparent 2px 7px); }
.look.is-read i { background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.look.is-gone i { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 7px); }
</style>
