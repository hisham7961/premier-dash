/*
 * Asks again every few seconds while something goes on by itself on the server, and stops when it is over,
 * when nobody looks at the page, and when the page is left.
 */
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * @param {() => boolean} isUnderWay
 * @param {() => unknown} again
 */
export function useWhileUnderWay(isUnderWay, again, every = 5000) {
    let timer = null;

    onMounted(() => {
        timer = setInterval(() => { if (document.visibilityState !== 'hidden' && isUnderWay()) again(); }, every);
        // In a test nothing waits for it.
        timer?.unref?.();
    });
    onBeforeUnmount(() => clearInterval(timer));
}
