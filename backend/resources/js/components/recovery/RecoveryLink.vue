<script setup>
/* The link of one recovery, said once: whom it is for, and when it works. */
import { computed } from 'vue';
import LinkOnce from '../legal/LinkOnce.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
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
</script>

<template>
  <LinkOnce v-bind="said" @close="$emit('close')" />
</template>
