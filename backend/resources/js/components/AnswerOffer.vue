<script setup>
/*
 * What an answer offers to make: a file, the first draft of a contract, a draft in the strategic
 * center, or a piece of work for the AI employee somebody speaks with. Nothing is made until the reader presses, and then it is their own request, checked like any
 * other. A file is kept in their export history, and a draft opens on its page.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import { useRouter } from 'vue-router';
import RefusalNote from './legal/RefusalNote.vue';
import UiButton from './UiButton.vue';
import { contractTexts, exportsApi, legalWorkspace as api } from '../api/endpoints.js';
import { strategy } from '../api/strategy.js';
import { workforce } from '../api/workforce.js';
import { formatDate } from '../lib/format.js';
import { isolateFigures } from './figureText.js';
import { said } from '../lib/legalDuty.js';
import { saveResponse, tokenOf } from '../lib/download.js';
import { useAct } from '../composables/useAct.js';
import { useDraftsMade } from '../stores/draftsMade.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** An `offer` block of an answer. */
    offer: { type: Object, required: true },
    /** The answer it stands in. The same offer in another answer is another one. */
    turn: { type: [String, Number], default: null },
});

const { t, locale } = useI18n();
const router = useRouter();
const { busy, refusals, run } = useAct();
const made = ref(false);
const drafts = useDraftsMade();
/** Whoever left the answer, or the page it stood beside, while the draft was being made is not taken away from there. */
let isHere = true;
onBeforeUnmount(() => { isHere = false; });

/** What is made this way, and whose it is. Any other address is not called. */
const address = computed(() => /^\/legal\/entities\/(\d+)\/(advisor-packs|contract-texts)$/.exec(props.offer.path ?? '')
    ?? /^\/strategy\/companies\/(\d+)\/(plans|opportunities|decisions)$/.exec(props.offer.path ?? '')
    ?? /^\/workforce\/offices\/(\d+)\/employees\/(\d+)\/work$/.exec(props.offer.path ?? ''));
const isWork = computed(() => (props.offer.path ?? '').startsWith('/workforce/'));
const entity = computed(() => address.value?.[1] ?? null);
/** Where a draft of the strategic center opens once it is made. */
const opensAt = computed(() => ({ plans: '/strategy/plans', opportunities: '/strategy/pipeline', decisions: '/strategy/decisions' })[address.value?.[2]] ?? null);
const isDraft = computed(() => address.value?.[2] === 'contract-texts' || opensAt.value !== null);
const period = computed(() => {
    const { from, to } = props.offer.parameters ?? {};

    return from && to ? t('assistant.offer.period', { from: formatDate(from, locale.value), to: formatDate(to, locale.value) }) : null;
});

const key = computed(() => JSON.stringify([props.turn, props.offer.path, props.offer.parameters]));
/** Where the draft of this offer stands, once it was made. It is not made a second time. */
const drafted = computed(() => drafts.at[key.value] ?? props.offer.made ?? null);

const begin = () => run(async () => {
    const of = key.value;
    const askedAt = router.currentRoute.value.fullPath;
    // The answer it was offered in goes with it: the server makes one draft of one offer.
    const asked = { ...props.offer.parameters, ...(props.turn === null ? {} : { offered_in: props.turn }) };
    drafts.underWay[of] = true;
    try {
        if (opensAt.value !== null) {
            const { data } = await strategy.draft(entity.value, address.value[2], asked);
            drafts.at[of] = `${opensAt.value}/${data.id}?entity=${entity.value}`;
        } else {
            const { data } = await contractTexts.begin(entity.value, asked);
            drafts.at[of] = router.resolve({ name: 'legal.contractText', params: { text: data.id }, query: { entity: data.legal_entity_id } }).fullPath;
        }
    } finally {
        delete drafts.underWay[of];
    }
    if (isHere && router.currentRoute.value.fullPath === askedAt) router.push(drafts.at[of]);
});
/** The talk goes on beside it: the work opens where its reader follows the link. */
const take = () => run(async () => {
    const of = key.value;
    const { data } = await workforce.takeWork(entity.value, address.value[2], { ...props.offer.parameters, ...(props.turn === null ? {} : { offered_in: props.turn }) });
    drafts.at[of] = data.to;
});
async function make() {
    made.value = await run(async () => {
        const { data } = await api.advisorPack(entity.value, props.offer.parameters);
        const token = tokenOf(data.download_url);
        if (token === null) throw Object.assign(new Error(), { payload: { message: t('assistant.offer.failed'), message_ar: t('assistant.offer.failed') } });

        await saveResponse(await exportsApi.download(token), `advisor-pack.${data.format}`);
    });
}
</script>

<template>
  <section v-if="entity" class="offer">
    <p class="offer__head">
      <span class="quiet">{{ t(isWork ? (drafted ? 'assistant.offer.given' : 'assistant.offer.asWork') : drafted ? 'assistant.offer.drafted' : 'assistant.offer.kicker') }}</span>
      <strong class="offer__name"><bdi>{{ isWork && offer.parameters?.question ? offer.parameters.question : said(offer.label, locale) }}</bdi></strong>
    </p>
    <p v-if="offer.about || period" class="quiet offer__line">
      <bdi v-if="offer.about">{{ offer.about }}</bdi>
      <span v-if="period">{{ isolateFigures(period) }}</span>
    </p>
    <ul v-if="offer.holds?.length" class="offer__holds">
      <li v-for="part in offer.holds" :key="part.en">{{ said(part, locale) }}</li>
    </ul>
    <p v-if="!offer.can_make" class="offer__line">{{ said(offer.why_not, locale) }}</p>
    <p v-else-if="drafted" class="offer__line"><RouterLink :to="drafted">{{ t(isWork ? 'assistant.offer.openWork' : 'assistant.offer.openDraft') }}</RouterLink></p>
    <div v-else class="offer__act">
      <UiButton size="sm" variant="secondary" :loading="busy || Boolean(drafts.underWay[key])" @click="isWork ? take() : isDraft ? begin() : make()">{{ t(isWork ? 'assistant.offer.giveWork' : opensAt ? 'assistant.offer.draft' : isDraft ? 'legal.contractText.begin.draftDo' : 'assistant.offer.make') }}</UiButton>
      <span v-if="made" role="status">{{ t('assistant.offer.made') }}</span>
    </div>
    <RefusalNote :reasons="refusals" />
  </section>
</template>

<style scoped>
.offer {
    display: grid;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-4);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.offer__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; }
.offer__name { font-size: var(--type-2); font-weight: var(--weight-word); }
.offer__line { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; }
/* The way to what came of it is seen to be one. */
.offer__line a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.offer__holds { display: grid; gap: var(--space-1); margin: 0; padding-inline-start: var(--space-5); list-style: disc; }
.offer__act { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.quiet { color: var(--text-muted); }
</style>
