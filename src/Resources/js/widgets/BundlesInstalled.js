// The tile "Installed packages" of the tab "Bundles" (widget sulu_bundles_installed): the direct packages of the project
// as they are installed right now, in Sulu's table: name, version (with the alias of a development version) and where the
// package comes from. Packages of the vendors named in sulu_dashboard.bundles.highlight_vendors come first and are bold; a
// folder of the disk or a development version in production is red.
// data: {total, packages: [{name, version, alias, origin, highlight, problem}]}, see BundlesTileData on the server. What it
// may hold: bundles.js.
import React from 'react';
import {Button, Table} from 'sulu-admin-bundle/components';
import Card from 'sulu-admin-bundle/components/Card';
import {translate} from 'sulu-admin-bundle/utils';
import {normalizeInstalled, originKey} from '../bundles';
import {visibleRows} from '../system';
import {tx} from '../utils';
import styles from '../dashboard.scss';

const VISIBLE_ROWS = 15;

// a cell that never breaks: a long name is cut with an ellipsis, the full text is the title
const Fixed = ({children, className}) => <span className={[styles.fixedCell, className].filter(Boolean).join(' ')} title={typeof children === 'string' ? children : undefined}>{children}</span>;

export default class BundlesInstalled extends React.Component {
    state = {expanded: false};

    handleToggle = () => this.setState({expanded: !this.state.expanded});

    render() {
        const {widget, data} = this.props;
        const {expanded} = this.state;
        const {total, packages} = normalizeInstalled(data);
        const visible = visibleRows(packages, expanded, VISIBLE_ROWS);

        return (
            <Card>
                <h2 className={styles.title}>{tx(widget.title)}</h2>
                {total === 0
                    ? <p className={styles.meta}>{translate('sulu_dashboard.bundles_installed_none')}</p>
                    : <p className={styles.meta}>{translate('sulu_dashboard.bundles_installed_hint', {count: total})}</p>
                }
                {total > 0 &&
                    <div className={styles.tableWrap}>
                        <Table skin="light">
                            <Table.Header>
                                <Table.HeaderCell>{translate('sulu_dashboard.system_col_package')}</Table.HeaderCell>
                                <Table.HeaderCell>{translate('sulu_dashboard.bundles_col_version')}</Table.HeaderCell>
                                <Table.HeaderCell>{translate('sulu_dashboard.bundles_col_origin')}</Table.HeaderCell>
                            </Table.Header>
                            <Table.Body>
                                {visible.map((entry) => {
                                    const origin = originKey(entry.origin);

                                    return (
                                        <Table.Row id={entry.name} key={entry.name}>
                                            <Table.Cell><Fixed className={entry.highlight ? styles.highlighted : undefined}>{entry.name}</Fixed></Table.Cell>
                                            <Table.Cell>
                                                <div className={styles.cellStack}>
                                                    <Fixed className={entry.problem ? styles.severityTitleError : undefined}>{entry.version}</Fixed>
                                                    {entry.alias && <Fixed className={[styles.rowText, styles.fullLine].join(' ')}>{translate('sulu_dashboard.bundles_alias_of', {alias: entry.alias})}</Fixed>}
                                                </div>
                                            </Table.Cell>
                                            <Table.Cell><Fixed className={entry.problem ? styles.severityTitleError : undefined}>{origin ? translate(origin) : '–'}</Fixed></Table.Cell>
                                        </Table.Row>
                                    );
                                })}
                            </Table.Body>
                        </Table>
                        {packages.length > VISIBLE_ROWS &&
                            <div className={styles.more}>
                                <Button onClick={this.handleToggle} skin="link">
                                    {expanded
                                        ? translate('sulu_dashboard.show_less')
                                        : translate('sulu_dashboard.show_all', {count: packages.length})}
                                </Button>
                            </div>
                        }
                    </div>
                }
            </Card>
        );
    }
}
