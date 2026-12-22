<script setup>
/*
 * A file an answer offers to make. Nothing is made until the reader presses, and then it is their
 * own request, checked like any other and kept in their export history.
 */
import { computed, ref } from 'vue';
import RefusalNote from './legal/RefusalNote.vue';
import UiButton from './UiButton.vue';
import { exportsApi, legalWorkspace as api } from '../api/endpoints.js';
import { formatDate } from '../lib/format.js';
import { isolateFigures } from './figureText.js';
import { said } from '../lib/legalDuty.js';
import { saveResponse, tokenOf } from '../lib/download.js';
import { useAct } from '../composables/useAct.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** An `offer` block of an answer. */
    offer: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const made = ref(false);

/** The one kind of file that is made this way, and whose it is. Any other address is not called. */
const entity = computed(() => /^\/legal\/entities\/(\d+)\/advisor-packs$/.exec(props.offer.path ?? '')?.[1] ?? null);
const period = computed(() => {
    const { from, to } = props.offer.parameters ?? {};

    return from && to ? t('assistant.offer.period', { from: formatDate(from, locale.value), to: formatDate(to, locale.value) }) : null;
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
      <span class="quiet">{{ t('assistant.offer.kicker') }}</span>
      <strong class="offer__name">{{ said(offer.label, locale) }}</strong>
    </p>
    <p v-if="offer.about || period" class="quiet offer__line">
      <bdi v-if="offer.about">{{ offer.about }}</bdi>
      <span v-if="period">{{ isolateFigures(period) }}</span>
    </p>
    <ul v-if="offer.holds?.length" class="offer__holds">
      <li v-for="part in offer.holds" :key="part.en">{{ said(part, locale) }}</li>
    </ul>
    <p v-if="!offer.can_make" class="offer__line">{{ said(offer.why_not, locale) }}</p>
    <div v-else class="offer__act">
      <UiButton size="sm" variant="secondary" :loading="busy" @click="make">{{ t('assistant.offer.make') }}</UiButton>
      <span v-if="made" role="status">{{ t('assistant.offer.made') }}</span>
    </div>
    <RefusalNote :reasons="refusals" />
  </section>
</template>

<style scoped>
.offer {
    display: grid;
    gap: 8px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    font-size: 13.5px;
    line-height: 1.6;
}
.offer__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; margin: 0; }
.offer__name { font-size: 16px; font-weight: 600; }
.offer__line { display: flex; flex-wrap: wrap; gap: 2px 14px; margin: 0; }
.offer__holds { display: grid; gap: 2px; margin: 0; padding-inline-start: 1.25rem; }
.offer__act { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; }
.quiet { color: var(--text-muted); }
</style>
