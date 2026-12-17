// The tile "Updates" of the tab "Bundles" (widget sulu_bundles_updates): the direct packages with a newer version, in
// Sulu's table. A simple update (green: "composer update" is enough) is apart from a new major version (yellow: the
// composer.json has to change), and a package that changed after the check has a section of its own, so it never gets a
// wrong "update available". The column "Changes" links to the release notes (GitHub or GitLab, in a new tab).
// data: {state, command, checkedAt, reason, detail, updates: [{package, installed, latest, kind, highlight, link}]}, see
// BundlesTileData on the server. What it may hold and how it becomes sections: bundles.js.
import React from 'react';
import {Button, Icon, Table} from 'sulu-admin-bundle/components';
import Card from 'sulu-admin-bundle/components/Card';
import {translate} from 'sulu-admin-bundle/utils';
import {normalizeUpdates} from '../bundles';
import {visibleRows} from '../system';
import {formatDate, tx} from '../utils';
import styles from '../dashboard.scss';

const VISIBLE_ROWS = 10;

// per kind: the icon in front of the section, its colour, the colour of the new version, and the translation keys
const SECTIONS = {
    safe: {icon: 'su-check-circle', iconClass: styles.severityOk, versionClass: styles.versionSafe, title: 'sulu_dashboard.bundles_section_safe', hint: 'sulu_dashboard.bundles_section_safe_hint'},
    major: {icon: 'su-exclamation-circle', iconClass: styles.severityWarning, versionClass: styles.versionMajor, title: 'sulu_dashboard.bundles_section_major', hint: 'sulu_dashboard.bundles_section_major_hint'},
    changed: {icon: 'su-exclamation-circle', iconClass: styles.severityWarning, versionClass: undefined, title: 'sulu_dashboard.bundles_section_changed', hint: 'sulu_dashboard.bundles_section_changed_hint'},
};

// a cell that never breaks: a long name is cut with an ellipsis, the full text is the title
const Fixed = ({children, className}) => <span className={[styles.fixedCell, className].filter(Boolean).join(' ')} title={typeof children === 'string' ? children : undefined}>{children}</span>;

export default class BundlesUpdates extends React.Component {
    state = {expanded: {}};

    handleToggle = (kind) => this.setState({expanded: {...this.state.expanded, [kind]: !this.state.expanded[kind]}});

    renderMessage(kind, title, hint, detail) {
        const icons = {ok: 'su-check-circle', warning: 'su-exclamation-circle'};
        const classes = {ok: styles.severityOk, warning: styles.severityWarning};

        return (
            <div className={styles.systemMessage}>
                <Icon className={classes[kind]} name={icons[kind]} />
                <div>
                    <div>{title}</div>
                    {hint && <div className={styles.rowText}>{hint}</div>}
                    {detail && <div className={styles.rowText}>{detail}</div>}
                </div>
            </div>
        );
    }

    renderSection({kind, entries}, command) {
        const settings = SECTIONS[kind];
        const expanded = !!this.state.expanded[kind];
        const visible = visibleRows(entries, expanded, VISIBLE_ROWS);
        const showVersions = 'changed' !== kind;

        return (
            <div className={styles.systemSection} key={kind}>
                <h3 className={styles.systemSubtitle}>
                    <Icon className={[styles.sectionIcon, settings.iconClass].join(' ')} name={settings.icon} />
                    {translate(settings.title)}
                </h3>
                <p className={styles.meta}>{translate(settings.hint, {command})}</p>
                <div className={styles.tableWrap}>
                    <Table skin="light">
                        <Table.Header>
                            {[
                                <Table.HeaderCell key="package">{translate('sulu_dashboard.system_col_package')}</Table.HeaderCell>,
                                ...(showVersions
                                    ? [
                                        <Table.HeaderCell key="version">{translate('sulu_dashboard.bundles_col_update')}</Table.HeaderCell>,
                                        <Table.HeaderCell key="changes">{translate('sulu_dashboard.bundles_col_changes')}</Table.HeaderCell>,
                                    ]
                                    : []),
                            ]}
                        </Table.Header>
                        <Table.Body>
                            {visible.map((entry) => (
                                <Table.Row id={entry.package} key={entry.package}>
                                    {[
                                        <Table.Cell key="package"><Fixed className={entry.highlight ? styles.highlighted : undefined}>{entry.package}</Fixed></Table.Cell>,
                                        ...(showVersions
                                            ? [
                                                <Table.Cell key="version">
                                                    <Fixed>
                                                        {entry.installed}
                                                        <span className={styles.versionArrow}>{' → '}</span>
                                                        <span className={settings.versionClass}>{entry.latest}</span>
                                                    </Fixed>
                                                </Table.Cell>,
                                                <Table.Cell key="changes">
                                                    {entry.link
                                                        ? <a className={styles.externalLink} href={entry.link} rel="noopener noreferrer" target="_blank" title={translate('sulu_dashboard.bundles_opens_new_tab')}>{translate('sulu_dashboard.bundles_changes')}</a>
                                                        : <span className={styles.rowText}>–</span>
                                                    }
                                                </Table.Cell>,
                                            ]
                                            : []),
                                    ]}
                                </Table.Row>
                            ))}
                        </Table.Body>
                    </Table>
                    {entries.length > VISIBLE_ROWS &&
                        <div className={styles.more}>
                            <Button onClick={() => this.handleToggle(kind)} skin="link">
                                {expanded
                                    ? translate('sulu_dashboard.show_less')
                                    : translate('sulu_dashboard.show_all', {count: entries.length})}
                            </Button>
                        </div>
                    }
                </div>
            </div>
        );
    }

    render() {
        const {widget, data} = this.props;
        const {state, command, checkedAt, reason, detail, counts, sections} = normalizeUpdates(data);
        const checked = checkedAt ? formatDate(checkedAt) : '';

        return (
            <Card>
                <h2 className={styles.title}>{tx(widget.title)}</h2>
                {'never' === state && this.renderMessage('warning', translate('sulu_dashboard.bundles_never'), translate('sulu_dashboard.bundles_check_never_hint', {command}))}
                {'unavailable' === state && this.renderMessage('warning', translate('sulu_dashboard.bundles_could_not_run'), reason ? tx(reason) : null, detail)}
                {'ok' === state && this.renderMessage('ok', translate('sulu_dashboard.bundles_all_current'), checked ? translate('sulu_dashboard.bundles_checked_on', {date: checked}) : null)}
                {'updates' === state && counts.total > 0 &&
                    <div className={styles.factsHead}>
                        <span>{translate('sulu_dashboard.bundles_headline', {count: counts.total, safe: counts.safe})}</span>
                    </div>
                }
                {sections.map((section) => this.renderSection(section, command))}
                {'updates' === state && checked && <p className={styles.rowText}>{translate('sulu_dashboard.bundles_checked_on', {date: checked})}</p>}
            </Card>
        );
    }
}
