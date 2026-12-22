/*
 * A page whose every figure is supposed says so once, at its head. Its figures then go without the
 * badge: on every cell of every table it is a word a reader learns to skip, and the one page where
 * it matters most would be the one that taught them to.
 */
import { inject, provide } from 'vue';

const SAID = Symbol('the page says that its figures are estimates');

/** For the page that says it. */
export const sayFiguresAreSupposed = () => provide(SAID, true);

/** For a figure: whether the page around it has already said so. */
export const figuresAreSupposed = () => inject(SAID, false);
