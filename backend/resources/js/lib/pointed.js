/*
 * What is pointed at in a list and in the drawing over it is one matter: whoever goes there with the keyboard lights it as a pointer does.
 *
 *     <ul v-on="away(() => { near = null; })">
 *       <li v-for="row in rows" v-on="toward(() => { near = row.key; })">
 */
export const toward = (light) => ({ pointerenter: light, focusin: light });
export const away = (rest) => ({ pointerleave: rest, focusout: rest });
