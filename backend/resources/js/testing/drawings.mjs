/*
 * One drawing at a time, opened where every page is opened. `show` answers what it draws: `tables` as rows of words,
 * `slider` as the place the arrow keys move in, `marks(name)` as the pieces whose class is that.
 */
import { openPage } from './openPage.mjs';
import { routes } from '../router.js';

const { h, defineComponent } = await import('vue');
let drawn = () => null;
routes.push({ path: '/probe-drawings', component: defineComponent({ setup: () => () => drawn() }) });

const plain = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const classes = (piece) => { const names = piece.props.class; return (typeof names === 'string' ? names : '').split(/\s+/); };

export async function show(component, props, { slots = {}, ...reader } = {}) {
    drawn = () => h('section', { 'data-drawing': '' }, [h(component, props, slots)]);
    const page = await openPage('/probe-drawings', { locale: 'en', ...reader });
    const every = (of) => of.children.flatMap((child) => [child, ...every(child)]);
    // Whatever the frame of the page holds beside it is no part of the drawing.
    const root = page.all('section').find((piece) => 'data-drawing' in piece.props).children.find(({ tag }) => !tag.startsWith('#'));

    return Object.assign(page, {
        root,
        plain: () => plain(page.text()),
        tables: () => page.all('table').map((table) => table.all('tr').map((row) => row.children.filter(({ tag }) => tag === 'th' || tag === 'td').map((cell) => plain(cell.text())))),
        slider: () => page.all('div').find((piece) => piece.props.role === 'slider'),
        marks: (name) => every(root).filter((piece) => classes(piece).includes(name)),
        every: () => every(root),
        press: (key) => page.fire(page.all('div').find((piece) => piece.props.role === 'slider'), 'keydown', { key }),
    });
}
