/*
 * Lime says "this waits for you". Where the step belongs to somebody else the same piece keeps its words and stands on graphite.
 *
 *     <Tile v-bind="onSignal(mayRecord)" :title="…">
 */
export const onSignal = (isYours) => (isYours ? { rank: 'signal' } : { hue: 'graphite' });
