/**
 * The published versions of the docs, one per minor version, as the Pages
 * workflow lists them in `versions.json` at the site root:
 *
 *     { "latest": "v0.2", "versions": [ { "version": "v0.2", "release": "v0.2.1" }, … ] }
 *
 * `release` is the newest release of that minor version, whose pages it holds.
 *
 * Read in the browser rather than built in, because a version is built from
 * its own release and not again until its next patch: a list written into the
 * 0.1 pages would never name 0.2. Fetched once per page load and shared by
 * everything that asks.
 *
 * The site root is the latest version, and every version also lives under its
 * own folder, so `/wp-toolkit/commands/update` and
 * `/wp-toolkit/v0.1/commands/update` are the same page in two versions.
 */

import { computed, ref } from 'vue';
import { useData, useRoute } from 'vitepress';

const list = ref( null );
let request = null;

function load( root ) {
	if ( ! request && 'undefined' !== typeof window ) {
		request = fetch( root + 'versions.json' )
			.then( ( response ) => ( response.ok ? response.json() : null ) )
			.then( ( data ) => ( list.value = data ) )
			.catch( () => null );
	}
}

export function useVersions() {
	const { site, theme } = useData();
	const route = useRoute();

	const root = computed( () => theme.value.docsSiteRoot || site.value.base );
	const version = computed( () => theme.value.docsVersion || null );
	const release = computed( () => theme.value.docsRelease || null );

	load( root.value );

	// The page's path below its version, e.g. `commands/update`.
	const path = computed( () =>
		route.path.startsWith( site.value.base )
			? route.path.slice( site.value.base.length )
			: ''
	);

	function home( name ) {
		return root.value + ( list.value && name === list.value.latest ? '' : name + '/' );
	}

	// The same page in another version, or that version's home when it has no
	// such page: renamed since, or not written yet.
	async function go( name ) {
		const target = home( name ) + path.value;

		try {
			const response = await fetch( target, { method: 'HEAD' } );
			window.location.href = response.ok ? target : home( name );
		} catch {
			window.location.href = home( name );
		}
	}

	return { list, version, release, home, go, path };
}
