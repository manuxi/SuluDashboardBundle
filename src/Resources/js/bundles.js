// The pure logic of the tiles "Updates" and "Installed packages" of the tab "Bundles": what the server hands over becomes
// data the components can rely on. No Sulu imports, so it runs under node (tests/js/bundles.test.mjs).
// The tile of notices is a tile of facts: facts.js. What the server sends: BundlesTileData.php.
import {isWebLink} from './system.js';

// the kinds of an update, in the order they are shown: a simple update (composer update is enough), a new major version
// (the composer.json has to change), and a package that changed after the check (the result no longer fits)
export const KINDS = ['safe', 'major', 'changed'];

const STATES = ['never', 'unavailable', 'ok', 'updates'];

// where a package comes from: translation keys
const ORIGIN_KEYS = {
    dist: 'sulu_dashboard.bundles_origin_dist',
    vcs: 'sulu_dashboard.bundles_origin_vcs',
    inline: 'sulu_dashboard.bundles_origin_inline',
    path: 'sulu_dashboard.bundles_origin_path',
};

// translation key of an origin; null for an unknown one
export const originKey = (origin) => (Object.prototype.hasOwnProperty.call(ORIGIN_KEYS, origin) ? ORIGIN_KEYS[origin] : null);

const objects = (value) => (Array.isArray(value) ? value.filter((entry) => entry && typeof entry === 'object') : []);

const text = (value) => (typeof value === 'string' && value !== '' ? value : null);

const count = (updates, kind) => updates.filter((update) => update.kind === kind).length;

// the data of the tile "Updates": a known state, the updates in sections (a section that is empty is left out), and the
// numbers counted from the entries themselves. A state "updates" without an entry is "ok", an unknown state "never".
export const normalizeUpdates = (data) => {
    const source = data && typeof data === 'object' ? data : {};
    const updates = objects(source.updates)
        .filter((entry) => text(entry.package) && KINDS.includes(entry.kind))
        .map((entry) => ({
            package: entry.package,
            installed: text(entry.installed),
            latest: text(entry.latest),
            kind: entry.kind,
            highlight: entry.highlight === true,
            link: isWebLink(entry.link) ? entry.link : null,
        }));

    let state = STATES.includes(source.state) ? source.state : 'never';
    if ('updates' === state && updates.length === 0) {
        state = 'ok';
    }

    const safe = count(updates, 'safe');
    const major = count(updates, 'major');

    return {
        state,
        command: text(source.command) || '',
        checkedAt: text(source.checkedAt),
        reason: text(source.reason),
        detail: text(source.detail),
        counts: {total: safe + major, safe, major, changed: count(updates, 'changed')},
        sections: 'updates' === state
            ? KINDS.map((kind) => ({kind, entries: updates.filter((update) => update.kind === kind)})).filter((section) => section.entries.length > 0)
            : [],
    };
};

// the data of the tile "Installed packages": the packages as the component shows them, in the order the server sent them
export const normalizeInstalled = (data) => {
    const source = data && typeof data === 'object' ? data : {};
    const packages = objects(source.packages)
        .filter((entry) => text(entry.name))
        .map((entry) => ({
            name: entry.name,
            version: text(entry.version) || '–',
            alias: text(entry.alias),
            origin: text(entry.origin),
            highlight: entry.highlight === true,
            problem: entry.problem === true,
        }));

    return {total: packages.length, packages};
};
