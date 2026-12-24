/*
 * A page whose every figure is supposed says so once, at its head. Its figures then go without the
 * badge: on every cell of every table it is a word a reader learns to skip, and the one page where
 * it matters most would be the one that taught them to.
 *
 * The reason its leading figure is missing is said beside that figure, and is the reason for most of
 * the others. A table asks what has been said above it and does not say it again.
 */
import { inject, provide, ref } from 'vue';

const SAID = Symbol('the page says that its figures are estimates');
const BASIS = Symbol('what the page says once that several of its estimates rest on');
const REASON = Symbol('why the figure the page leads with is missing');

/** For the page that says it. */
export const sayFiguresAreSupposed = () => provide(SAID, true);

/** For a figure: whether the page around it has already said so. */
export const figuresAreSupposed = () => inject(SAID, false);

/** @param {import('vue').Ref<string|null>} basis the sentence that stands once above the figures that share it */
export const sayBasisAbove = (basis) => provide(BASIS, basis);
export const basisSaidAbove = () => inject(BASIS, ref(null));

/** @param {import('vue').Ref<string|null>} reason the sentence that stands beside the leading figure */
export const sayReasonAbove = (reason) => provide(REASON, reason);
export const reasonSaidAbove = () => inject(REASON, ref(null));
