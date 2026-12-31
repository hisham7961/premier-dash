<script setup>
/* How near they are and what that is made of, what they changed last, how much was seen of each side of them, and then who they are to us and the pages that are read. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ClosenessTile from './ClosenessTile.vue';
import FactList from '../../legal/FactList.vue';
import Gripping from '../../layout/Gripping.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import PriceMove from './PriceMove.vue';
import ResourceState from '../../ResourceState.vue';
import RivalPages from './RivalPages.vue';
import SidesSeen from './SidesSeen.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { changeAsMatter, labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    rival: { type: Object, required: true },
    /** Their kind, their countries and their address, where the head of the page has no room for them. */
    who: { type: String, default: null },
});
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fields } = useRivalForms();
const dialog = useDialog(() => emit('changed'));
const word = (key, values) => t(`strategy.rivals.overview.${key}`, values);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));

/** The answers that stand against each other on a term of their prices, one time each. */
const answersOn = (term) => {
    const said = new Set([props.rival, ...(props.rival.terms?.also_said ?? [])].map((one) => one[term]).filter((one) => one && one !== 'unknown'));

    return [...said].map((one) => t(`strategy.rivals.words.${term}.${one}`)).join(locale.value === 'ar' ? '، ' : ', ');
};
const facts = computed(() => {
    const { kind, markets, tax, shipping, terms, address, aliases } = props.rival;
    const termsOf = (one) => `${t(`strategy.rivals.words.tax.${one.tax}`)}. ${t(`strategy.rivals.words.shipping.${one.shipping}`)}`;
    const saidOn = (term, value) => (terms?.disputed?.includes(term) ? word('twoAnswers', { said: answersOn(term) }) : `${t(`strategy.rivals.words.${term}.${value}`)}.`);
    const before = (kind.is_said_by_a_person ? kind.worked_out !== kind.value : true) && kind.out_of_date ? sentenceOf(kind.out_of_date, locale.value) : null;
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });

    return [
        line('kind', labelOf(kind, locale.value), { note: kind.is_said_by_a_person
            ? word('saidBy', { name: asWritten(kind.said_by ?? word('somebody')), day: formatDate(kind.said_at, locale.value) })
            : [word('workedOut'), before].filter(Boolean).join(' ') }),
        line('because', kind.is_said_by_a_person ? asWritten(kind.said_because) : sentencesOf(kind.because, locale.value).join(' ') || null),
        // What somebody said goes first, and what was worked out is still told where it differs.
        line('reckoned', kind.is_said_by_a_person && kind.worked_out && kind.worked_out !== kind.value ? t(`strategy.rivals.words.kinds.${kind.worked_out}`) : null, { note: [before, ...sentencesOf(kind.worked_out_because, locale.value)].filter(Boolean).join(' ') }),
        ...(kind.also_said ?? []).map((other, at) => line('alsoSaid', labelOf(other, locale.value), {
            key: `alsoSaid${at}`, note: [word('saidBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }), other.because ? asWritten(other.because) : null].filter(Boolean).join(' '),
        })),
        // Where they sell and in what they compete stands at the head of the page. Here only that it is not known.
        line('markets', markets?.length ? null : t('strategy.parts.notKnown')),
        line('terms', `${saidOn('tax', tax)} ${saidOn('shipping', shipping)}`, { note: word(terms?.disputed?.length ? 'termsDisputed' : 'termsNote') }),
        ...(terms?.also_said ?? []).map((other, at) => line('alsoSaid', [termsOf(other), other.scope ? asWritten(other.scope) : null].filter(Boolean).join(' '), {
            key: `alsoTerms${at}`, note: word('saidBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }),
        })),
        line('address', props.rival.pages.some((page) => page.address === address) ? null : address, { sentence: false }),
        line('aliases', aliases?.length ? aliases.map(asWritten).join(locale.value === 'ar' ? '، ' : ', ') : null),
    ];
});
/** What they changed last, whatever it weighs. */
const news = useStrategyResource((ask) => ask('/rival-changes', { rival: props.rival.id, per_page: 1 }), { also: () => props.rival.id });
const lately = computed(() => (news.data.value?.data ?? []).slice(0, 1).map((one) => changeAsMatter(one, locale.value, word('lately'))));

const sayKind = () => dialog.ask(() => ({
    title: word('changeKind'), about: inLocale(props.rival, 'name', locale.value), body: word('changeKindNote'), fields: fields.kind.value, held: props.rival.kind.is_said_by_a_person ? { kind: props.rival.kind.value, because: props.rival.kind.said_because } : {},
    send: (body) => center.patch(`/rivals/${props.rival.id}`, { kind: body.kind ?? null, ...(body.kind ? { because: body.because } : {}) }),
}));
/** What two answers stand on is left open: whoever saves says which one holds. */
const sayTerms = () => dialog.ask(() => {
    const { terms, tax, shipping, scope } = props.rival;
    const isOpen = (key) => (terms?.disputed ?? []).includes(key);

    return {
        title: word('changeTerms'), about: inLocale(props.rival, 'name', locale.value), body: word('changeTermsNote'),
        fields: fields.terms.value.map((field) => (isOpen(field.key) ? { ...field, hint: [word('twoToSettle', { said: answersOn(field.key) }), field.hint].filter(Boolean).join(' ') } : field)),
        held: Object.fromEntries(Object.entries({ tax, shipping, scope }).filter(([key]) => !isOpen(key))),
        send: (body) => center.patch(`/rivals/${props.rival.id}`, body),
    };
});
</script>

<template>
  <Gripping form="step" :rows="[170, 190]">
    <template #lead="{ grips }"><ClosenessTile :rival="rival" :grips="grips" /></template>
    <template #beside="{ grips }">
      <NeedsYou v-if="news.data.value" :title="word('lately')" :items="lately" :nothing="t('strategy.rivals.changes.none')" :grips="grips" :more="{ label: t('strategy.rivals.directory.allChanges'), to: `/strategy/competitors/${rival.id}?tab=changes` }">
        <template #first="{ item }"><PriceMove v-if="item.one.is?.amount" class="moved" :was="item.one.was" :is="item.one.is" :percent="item.one.percent" bars /></template>
      </NeedsYou>
      <Tile v-else :title="word('lately')" :wide="12"><ResourceState :resource="news" :rows="2" /></Tile>
    </template>
    <SidesSeen :rival="rival" />
  </Gripping>

  <div class="pair">
    <CenterRegion :title="word('who')" :subtitle="who">
      <template v-if="mayJudge" #actions>
        <UiButton size="sm" @click="sayKind">{{ word('changeKind') }}</UiButton>
        <UiButton size="sm" @click="sayTerms">{{ word('changeTerms') }}</UiButton>
      </template>
      <FactList :facts="facts" />
    </CenterRegion>
    <RivalPages :rival="rival" @changed="emit('changed')" />
  </div>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.moved { margin-block-start: var(--space-3); }
.pair { display: grid; align-items: start; gap: var(--space-2); }
@media (min-width: 1100px) { .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
