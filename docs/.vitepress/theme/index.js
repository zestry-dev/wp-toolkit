/**
 * The default theme, plus the few rules the pages need where they were written
 * for GitHub's renderer first, the "Ask your agent" menu, and the version
 * dropdown with its banner on a release that is not the latest.
 */

import { h } from 'vue';
import { useData } from 'vitepress';
import DefaultTheme from 'vitepress/theme';
import AskAgent from './AskAgent.vue';
import VersionBanner from './VersionBanner.vue';
import VersionSwitcher from './VersionSwitcher.vue';
import './custom.css';

export default {
	extends: DefaultTheme,

	Layout() {
		const { page } = useData();

		return h( DefaultTheme.Layout, null, {
			// In the top bar on every page.
			'nav-bar-content-after': () => [
				h( VersionSwitcher ),
				h( AskAgent, { compact: true } ),
			],

			// Above every page of an older release, and above the first page,
			// where a newcomer decides whether to read on.
			'doc-before': () => [
				h( VersionBanner ),
				page.value.relativePath === 'index.md'
					? h( 'div', { class: 'ask-agent-home' }, [ h( AskAgent ) ] )
					: null,
			],
		} );
	},
};
