// Run with: node --test tests/js/*.test.mjs   (Node 22 or newer, no packages needed)
import assert from 'node:assert/strict';
import {test} from 'node:test';
import {KINDS, normalizeInstalled, normalizeUpdates, originKey} from '../../src/Resources/js/bundles.js';

const update = (kind, name, extra = {}) => ({package: name, installed: '1.0.0', latest: '2.0.0', kind, highlight: false, link: null, ...extra});

test('without data the updates are "never checked" and the command is a text', () => {
    for (const data of [undefined, null, 'x', 5, {}, {state: 'nope'}, {updates: 'x'}]) {
        const result = normalizeUpdates(data);
        assert.equal(result.state, 'never');
        assert.equal(result.command, '');
        assert.deepEqual(result.sections, []);
        assert.deepEqual(result.counts, {total: 0, safe: 0, major: 0, changed: 0});
    }
});

test('the updates are grouped in the order safe, major, changed and empty sections are left out', () => {
    const result = normalizeUpdates({
        state: 'updates',
        updates: [update('changed', 'c/c'), update('major', 'm/m'), update('safe', 'a/a'), update('safe', 'b/b')],
    });

    assert.deepEqual(KINDS, ['safe', 'major', 'changed']);
    assert.deepEqual(result.sections.map((section) => section.kind), ['safe', 'major', 'changed']);
    assert.deepEqual(result.sections[0].entries.map((entry) => entry.package), ['a/a', 'b/b']);

    const onlyMajor = normalizeUpdates({state: 'updates', updates: [update('major', 'm/m')]});
    assert.deepEqual(onlyMajor.sections.map((section) => section.kind), ['major']);
});

test('the numbers are counted from the entries, a package that changed is no update', () => {
    const result = normalizeUpdates({
        state: 'updates',
        counts: {total: 99, safe: 99, major: 99, changed: 99},
        updates: [update('safe', 'a/a'), update('safe', 'b/b'), update('major', 'm/m'), update('changed', 'c/c')],
    });

    assert.deepEqual(result.counts, {total: 3, safe: 2, major: 1, changed: 1});
});

test('a state "updates" without a usable entry is "ok"', () => {
    assert.equal(normalizeUpdates({state: 'updates', updates: []}).state, 'ok');
    assert.equal(normalizeUpdates({state: 'updates', updates: [update('nope', 'a/a'), {kind: 'safe'}, null, 'x']}).state, 'ok');
    assert.equal(normalizeUpdates({state: 'ok', updates: [update('safe', 'a/a')]}).sections.length, 0, 'sections only with updates');
});

test('only a web link becomes a link, a highlight needs a real true', () => {
    const result = normalizeUpdates({
        state: 'updates',
        updates: [
            update('safe', 'a/a', {link: 'https://github.com/a/a/releases', highlight: true}),
            update('safe', 'b/b', {link: 'javascript:alert(1)', highlight: 'yes'}),
            update('safe', 'c/c', {link: 'data:text/html,x'}),
        ],
    });
    const [a, b, c] = result.sections[0].entries;

    assert.equal(a.link, 'https://github.com/a/a/releases');
    assert.equal(a.highlight, true);
    assert.equal(b.link, null);
    assert.equal(b.highlight, false);
    assert.equal(c.link, null);
});

test('the reason and the detail of a failed check are kept as texts', () => {
    const result = normalizeUpdates({state: 'unavailable', reason: 'sulu_dashboard.system_updates_error_github_auth', detail: '', checkedAt: '2026-12-17T08:00:00+00:00', command: 'php bin/adminconsole x'});

    assert.equal(result.state, 'unavailable');
    assert.equal(result.reason, 'sulu_dashboard.system_updates_error_github_auth');
    assert.equal(result.detail, null);
    assert.equal(result.checkedAt, '2026-12-17T08:00:00+00:00');
    assert.equal(result.command, 'php bin/adminconsole x');
});

test('without data there are no installed packages', () => {
    for (const data of [undefined, null, 'x', {}, {packages: 'x'}]) {
        assert.deepEqual(normalizeInstalled(data), {total: 0, packages: []});
    }
});

test('the installed packages keep their order and get safe defaults', () => {
    const result = normalizeInstalled({
        total: 50,
        packages: [
            {name: 'a/a', version: 'dev-main', alias: '1.6.5', origin: 'path', highlight: true, problem: true},
            {name: 'b/b'},
            {version: '1.0.0'},
            null,
        ],
    });

    assert.equal(result.total, 2, 'counted from the entries');
    assert.deepEqual(result.packages[0], {name: 'a/a', version: 'dev-main', alias: '1.6.5', origin: 'path', highlight: true, problem: true});
    assert.deepEqual(result.packages[1], {name: 'b/b', version: '–', alias: null, origin: null, highlight: false, problem: false});
});

test('every origin has a translation key, an unknown one has none', () => {
    for (const origin of ['dist', 'vcs', 'inline', 'path']) {
        assert.match(originKey(origin), /^sulu_dashboard\.bundles_origin_/);
    }
    assert.equal(originKey('toString'), null);
    assert.equal(originKey(null), null);
    assert.equal(originKey('nope'), null);
});
