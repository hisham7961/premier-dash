/*
 * A figure that changed runs from the value that stood there to the new one, by the movement of the product (`runs()`).
 *
 * Where nothing stood before, or nothing does now, or the two are in different currencies, the new one is simply there. What
 * is written on the way is drawn only; the end is the decimal the server sent, letter for letter.
 */
import { onScopeDispose, ref, watch } from 'vue';
import { runs } from '../lib/motion.js';

const placesOf = (value) => String(value).split('.')[1]?.length ?? 0;

/**
 * @param {() => ?(string|number)} value the decimal of the figure as it should stand
 * @param {() => string} kin what two values must share for the way between them to mean anything
 * @returns {import('vue').Ref<?string>} the decimal on the way, or null while the figure stands
 */
export function useRunningFigure(value, kin) {
    const running = ref(null);
    let stop = () => {};

    watch([value, kin], ([to, now], [from, before]) => {
        const left = running.value ?? from;
        stop();
        if (now !== before) return;
        const places = Math.max(placesOf(from), placesOf(to));
        stop = runs(left, to, (one, isLast) => { running.value = isLast ? null : one.toFixed(places); });
    });
    onScopeDispose(() => stop());

    return running;
}
