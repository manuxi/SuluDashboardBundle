import {viewRegistry} from 'sulu-admin-bundle/containers';
import Dashboard from './Dashboard';
import widgetRegistry from './widgetRegistry';
import Activities from './widgets/Activities';
import OpenItems from './widgets/OpenItems';
import Translations from './widgets/Translations';
import SeoDetails from './widgets/SeoDetails';
import BundlesInstalled from './widgets/BundlesInstalled';
import BundlesUpdates from './widgets/BundlesUpdates';
import SystemFacts from './widgets/SystemFacts';
import SystemStorage from './widgets/SystemStorage';
import SystemVulnerabilities from './widgets/SystemVulnerabilities';
import Visitors from './widgets/Visitors';
import VisitorTile from './widgets/VisitorTile';
import Redirect from './Redirect';
import {METRIC_NAMES, widgetKey} from './logStats';

viewRegistry.add('sulu_dashboard.dashboard', Dashboard);
// stands on the path of a view that a tab has replaced (for example /log-stats) and opens the tab
viewRegistry.add('sulu_dashboard.redirect', Redirect);

// the custom tiles of this bundle use the same registry as the tiles of other bundles
widgetRegistry.add('sulu_open_items', OpenItems);
widgetRegistry.add('sulu_translations', Translations);
widgetRegistry.add('sulu_seo', SeoDetails);
widgetRegistry.add('sulu_activities', Activities);
// shown only when the log statistics are installed (VisitorsWidget on the server)
widgetRegistry.add('sulu_visitors', Visitors);
// the tiles of the tab "Visitors" (group visitors): one component, the metric comes from the server
METRIC_NAMES.forEach((metric) => widgetRegistry.add(widgetKey(metric), VisitorTile));

// the tiles of the tab "System": the facts (condition, versions, environment) share one component
widgetRegistry.add('sulu_system_vulnerabilities', SystemVulnerabilities);
widgetRegistry.add('sulu_system_storage', SystemStorage);
widgetRegistry.add('sulu_system_status', SystemFacts);
widgetRegistry.add('sulu_system_versions', SystemFacts);
widgetRegistry.add('sulu_system_environment', SystemFacts);

// the tiles of the tab "Bundles": the notices are facts like the condition of the tab "System"
widgetRegistry.add('sulu_bundles_updates', BundlesUpdates);
widgetRegistry.add('sulu_bundles_installed', BundlesInstalled);
widgetRegistry.add('sulu_bundles_notices', SystemFacts);

export {widgetRegistry};
