/*
 * A page that stands while the rows in it do not: handed to the `ResourceState` of the page for as long as a narrowing does not
 * answer, so that what narrows the list, and every act beside it, is not taken away with the rows.
 */
export const standing = { data: { value: {} }, state: { value: 'ready' }, load: () => {} };
