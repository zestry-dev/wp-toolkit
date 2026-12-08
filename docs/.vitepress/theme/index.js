/**
 * The default theme, plus the few rules the pages need where they were written
 * for GitHub's renderer first, and the "Ask your agent" menu.
 */

import { h } from 'vue';
import { useData } from 'vitepress';
import DefaultTheme from 'vitepress/theme';
import AskAgent from './AskAgent.vue';
import './custom.css';

export default {
	extends: DefaultTheme,

	Layout() {
		const { page } = useData();

		return h( DefaultTheme.Layout, null, {
			// In the top bar on every page.
			'nav-bar-content-after': () => h( AskAgent, { compact: true } ),

			// Above the first page, where a newcomer decides whether to read on.
			'doc-before': () =>
				page.value.relativePath === 'index.md'
					? h( 'div', { class: 'ask-agent-home' }, [ h( AskAgent ) ] )
					: null,
		} );
	},
};
