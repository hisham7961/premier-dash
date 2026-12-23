/*
 * What somebody typed and has not saved. Leaving by a link or by closing the window loses it, so both
 * ask first.
 */
import { onBeforeUnmount, onMounted } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { useI18n } from '../i18n/index.js';

/**
 * @param {() => boolean} isUnsaved whether there is something to lose now
 * @returns {() => boolean} asks, where there is, and says whether to go on
 */
export function useUnsaved(isUnsaved) {
    const { t } = useI18n();
    const mayLeave = () => !isUnsaved() || window.confirm(t('legal.letter.write.leave'));
    const hold = (event) => { if (isUnsaved()) event.preventDefault(); };

    onBeforeRouteLeave(() => mayLeave());
    onMounted(() => window.addEventListener('beforeunload', hold));
    onBeforeUnmount(() => window.removeEventListener('beforeunload', hold));

    return mayLeave;
}
