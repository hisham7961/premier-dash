/*
 * What somebody typed and has not saved. Leaving by a link or by closing the window loses it, so both
 * ask first.
 */
import { onBeforeUnmount, onMounted } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { askToLeave } from '../lib/leaving.js';
import { pageName } from './useWindowName.js';

/**
 * @param {() => boolean} isUnsaved whether there is something to lose now
 * @param {() => boolean} [isLostWithTheWindow] the same where the window is closed, if more is lost then than by going to another page
 * @returns {() => boolean|Promise<boolean>} asks, where there is, and says whether to go on
 */
export function useUnsaved(isUnsaved, isLostWithTheWindow = isUnsaved) {
    const mayLeave = () => !isUnsaved() || askToLeave(pageName());
    const hold = (event) => { if (isLostWithTheWindow()) event.preventDefault(); };

    onBeforeRouteLeave(() => mayLeave());
    onMounted(() => window.addEventListener('beforeunload', hold));
    onBeforeUnmount(() => window.removeEventListener('beforeunload', hold));

    return mayLeave;
}
