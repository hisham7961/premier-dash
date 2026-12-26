/*
 * A state that stands on a page for a moment has the name of the window for that moment only.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs';

const { createRenderer, h, nextTick, ref } = await import('vue');
const { i18nPlugin, setLocale } = await import('../i18n/index.js');
const { useWindowName } = await import('./useWindowName.js');

const node = () => ({ children: [], parent: null });
const { createApp } = createRenderer({
    createElement: node, createText: node, createComment: node, setText() {}, setElementText() {}, patchProp() {},
    insert(child, parent, before = null) { child.parent = parent; const at = parent.children.indexOf(before); parent.children.splice(at < 0 ? parent.children.length : at, 0, child); },
    remove(child) { child.parent?.children.splice(child.parent.children.indexOf(child), 1); },
    parentNode: (one) => one.parent, nextSibling: (one) => one.parent.children[one.parent.children.indexOf(one) + 1] ?? null,
});

test('the page has its name again when what stood over it is gone', async () => {
    const before = globalThis.document;
    globalThis.document = { ...before, title: '' };
    try {
        setLocale('en', true);
        const [record, isLoading] = [ref('One piece of work'), ref(true)];
        const Names = { props: ['name'], setup(props) { useWindowName(() => [props.name]); return () => h('p'); } };
        const app = createApp({ render: () => h('div', [h(Names, { name: record.value }), isLoading.value ? h(Names, { name: 'Loading' }) : null]) }).use(i18nPlugin);
        const root = node();
        app.mount(root);
        assert.match(document.title, /^Loading, /);

        record.value = 'Call the bank';
        isLoading.value = false;
        await nextTick();
        assert.match(document.title, /^Call the bank, /);

        app.unmount();
        assert.doesNotMatch(document.title, /bank|Loading/);
        assert.notEqual(document.title, '');
    } finally {
        globalThis.document = before;
    }
});
