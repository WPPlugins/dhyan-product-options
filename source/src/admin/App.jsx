import { applyFilters } from '@wordpress/hooks';
import AddonBuilder from './components/AddonBuilder/AddonBuilder';
import AppearanceSettings from './components/Appearance/AppearanceSettings';
import HelpPanel from './components/Help/HelpPanel';
import { ADMIN_HOOKS } from './extensionPoints';

/** The core's screens by `data-view`; extensions add theirs through `saue.admin.views`. */
export const CORE_VIEWS = {
	dashboard: AddonBuilder,
	appearance: AppearanceSettings,
	help: HelpPanel,
};

const App = ( { view } ) => {
	const views = applyFilters( ADMIN_HOOKS.views, { ...CORE_VIEWS } );
	const View = views[ view ] || AddonBuilder;

	return <View />;
};

export default App;
