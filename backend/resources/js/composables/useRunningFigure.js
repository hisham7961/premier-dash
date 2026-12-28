/*
 * A figure that changed runs from the value that stood there to the new one, in the time of a changed value.
 *
 * It never runs up from nought: where nothing stood before, or nothing does now, or the two are in different currencies,
 * the new one is simply there. What is written on the way is drawn only; the end is the decimal the server sent, letter for
 * letter. Under reduced motion nothing runs.
 */
import { onScopeDispose, ref, watch } from 'vue';
import { motionAllowed } from '../lib/motion.js';

const TIME = 240;
const settling = (share) => 1 - (1 - share) ** 3;

/**
 * @param {() => ?(string|number)} value the decimal of the figure as it should stand
 * @param {() => string} kin what two values must share for the way between them to mean anything
 * @returns {import('vue').Ref<?string>} the decimal on the way, or null while the figure stands
 */
export function useRunningFigure(value, kin) {
    const running = ref(null);
    let frame = null;
    const stand = () => {
        if (frame !== null) globalThis.cancelAnimationFrame?.(frame);
        frame = null;
        running.value = null;
    };

    watch([value, kin], ([to, now], [from, before]) => {
        const [start, end] = [from, to].map((one) => (one === null || one === undefined || one === '' ? Number.NaN : Number(one)));
        const left = running.value === null ? start : Number(running.value);
        stand();
        if (now !== before || !Number.isFinite(left) || !Number.isFinite(end) || left === end || !globalThis.requestAnimationFrame || !motionAllowed()) return;

        const places = Math.max(...[from, to].map((one) => String(one).split('.')[1]?.length ?? 0));
        let began = null;
        const step = (time) => {
            began ??= time;
            const share = (time - began) / TIME;
            if (!(share < 1)) { stand(); return; }
            running.value = (left + (end - left) * settling(share)).toFixed(places);
            frame = globalThis.requestAnimationFrame(step);
        };
        frame = globalThis.requestAnimationFrame(step);
    });
    onScopeDispose(stand);

    return running;
}
