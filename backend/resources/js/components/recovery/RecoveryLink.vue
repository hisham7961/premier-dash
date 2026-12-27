<script setup>
/*
 * The link of one recovery, said once: whom it is for, when it works, and what is told to them by voice
 * where they choose a new password. Where nothing reached them, whoever made it is asked to call them.
 */
import { computed } from 'vue';
import AskedOfYou from './AskedOfYou.vue';
import LinkOnce from '../legal/LinkOnce.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { word } from '../../lib/recoveries.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The server's answer to whoever made it, or null. It is held by the page that asked, and by nothing else. */
    made: { type: Object, default: null },
});
defineEmits(['close']);

const { t, locale } = useI18n();

const said = computed(() => {
    if (props.made === null) return { link: null, title: '' };
    const { data, meta } = props.made;
    const at = (moment) => formatDateTime(moment, locale.value);

    return {
        link: meta.link,
        title: t('recovery.link.title', { name: asWritten(data.account.name) }),
        body: new Date(data.usable_from) > new Date()
            ? t('recovery.link.later', { from: at(data.usable_from), until: at(data.link.expires_at) })
            : t('recovery.link.now', { until: at(data.link.expires_at) }),
        note: locale.value === 'ar' ? meta.note_ar : meta.note,
    };
});

const number = computed(() => {
    const { spoken_number: digits, spoken_note: note, spoken_note_ar: noteAr } = props.made?.meta ?? {};

    return digits ? { digits, note: locale.value === 'ar' ? noteAr : note } : null;
});

const ask = computed(() => word(props.made?.data.person_told?.ask, locale.value));
</script>

<template>
  <LinkOnce v-bind="said" @close="$emit('close')">
    <section v-if="number" class="number" aria-labelledby="told-by-voice">
      <h3 id="told-by-voice" class="number__label">{{ t('recovery.link.number') }}</h3>
      <p class="number__digits num" dir="ltr">{{ number.digits }}</p>
      <p class="number__note">{{ number.note }}</p>
    </section>
    <AskedOfYou v-if="ask" :title="t('recovery.one.tellThem')" :lines="[ask]" />
  </LinkOnce>
</template>

<style scoped>
.number {
    display: grid;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-4);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
}
.number > * { margin: 0; }
.number__label { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.number__digits {
    justify-self: start;
    font-size: var(--type-5);
    font-weight: 500;
    line-height: var(--leading-head);
    color: var(--text);
    user-select: all;
}
.number__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
