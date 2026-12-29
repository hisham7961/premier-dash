/** The pages stand on the day of the world they show, and time goes on in them. */
export const onThatDay = (now) => (now ? `{ const Real = Date, away = ${Date.parse(now)} - Real.now(); globalThis.Date = class extends Real { constructor(...all) { super(...(all.length > 0 ? all : [Real.now() + away])); } static now() { return Real.now() + away; } }; }` : '');
