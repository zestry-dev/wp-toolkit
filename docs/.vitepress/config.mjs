/**
 * The documentation site, built from docs/ as it is and published to GitHub Pages
 * by .github/workflows/pages.yml.
 *
 * The pages are written for GitHub's renderer first: a `README.md` is a folder's
 * index, a link points at a `.md` file or a folder, and notes are GitHub alert
 * blocks. VitePress reads all three as they are, so nothing here rewrites a page,
 * and the sidebar is read from the files rather than listed by hand, so a page
 * `composer docs` adds appears without an edit here.
 */

import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { markdownCopy } from './theme/markdown-copy.js';
import { defineConfig } from 'vitepress';
import llmstxt from 'vitepress-plugin-llms';

const ROOT = new URL( '..', import.meta.url ).pathname;

/**
 * Where this build is published, set by .github/workflows/pages.yml.
 *
 * The docs are published per minor version: `/wp-toolkit/v0.2/` holds the
 * newest 0.2.x release, and the site root is the latest of them. DOCS_RELEASE
 * names the tag a build is of; DOCS_VERSIONED puts it under its minor version
 * rather than at the root. A local build sets neither and is the unreleased
 * docs at the root.
 */
const SITE = 'https://zestry-dev.github.io';
const SITE_ROOT = '/wp-toolkit/';
const RELEASE = process.env.DOCS_RELEASE || null;
const VERSION = RELEASE ? RELEASE.replace( /^(v\d+\.\d+)\..*$/, '$1' ) : null;
const VERSIONED = Boolean( VERSION && process.env.DOCS_VERSIONED );
const BASE = SITE_ROOT + ( VERSIONED ? VERSION + '/' : '' );

/**
 * The guide pages, in the order a reader meets them.
 */
const GUIDE = [
	'getting-started',
	'first-plugin',
	'javascript',
	'testing',
	'shipping',
	'upgrading',
	'upgrading-0.4-and-older',
	'plugin',
	'troubleshooting',
	'errors',
	'cheat-sheet',
	'glossary',
	'rules',
	'for-agents',
];

function title( file ) {
	const heading = readFileSync( file, 'utf8' ).match( /^# (.+)$/m );

	return heading ? heading[ 1 ].replace( /`/g, '' ) : file;
}

function escape( text ) {
	return text.replace( /[.*+?^${}()|[\]\\/]/g, '\\$&' );
}

function link( file ) {
	return (
		'/' +
		relative( ROOT, file )
			.replace( /(^|\/)README\.md$/, '$1' )
			.replace( /\.md$/, '' )
	);
}

function pages( dir ) {
	return readdirSync( dir )
		.filter( ( name ) => name.endsWith( '.md' ) && name !== 'README.md' )
		.sort()
		.map( ( name ) => join( dir, name ) )
		.map( ( file ) => ( { text: title( file ), link: link( file ) } ) );
}

function section( dir, text ) {
	const path = join( ROOT, dir );
	const items = [ { text: 'Overview', link: link( join( path, 'README.md' ) ) } ];

	for ( const name of readdirSync( path ).sort() ) {
		const sub = join( path, name );

		if ( ! statSync( sub ).isDirectory() ) {
			continue;
		}

		items.push( {
			text: title( join( sub, 'README.md' ) ),
			link: link( join( sub, 'README.md' ) ),
			collapsed: true,
			items: pages( sub ),
		} );
	}

	return { text, collapsed: true, items: items.concat( pages( path ) ) };
}

export default defineConfig( {
	title: 'Zestry WP Toolkit',
	description:
		'Build WordPress plugins where a file is a feature, with modules copied into your plugin under your own namespace.',
	base: BASE,
	cleanUrls: true,
	lastUpdated: true,

	// Written as sitemap.xml beside the pages. A project site cannot serve a
	// robots.txt (only the domain root's is read), so the sitemap is submitted
	// in Search Console instead. Only the root's: a version under its own
	// folder is kept out of search, so results land on the latest.
	sitemap: VERSIONED ? undefined : { hostname: SITE + SITE_ROOT },

	head: [
		[ 'link', { rel: 'icon', type: 'image/svg+xml', href: BASE + 'favicon.svg' } ],
		// For an agent that fetches a page: the index of every page in Markdown.
		[ 'link', { rel: 'alternate', type: 'text/plain', title: 'llms.txt', href: BASE + 'llms.txt' } ],
		...( VERSIONED ? [ [ 'meta', { name: 'robots', content: 'noindex, follow' } ] ] : [] ),
		// Proves ownership of the site to Google Search Console. Public by
		// design: it grants nothing, it only has to be present.
		[
			'meta',
			{
				name: 'google-site-verification',
				content: 'RW9hfkNGIZ4vazDJmwvvgChQagZmatZ844M8P7e7cq4',
			},
		],
	],

	// A folder's README.md is its index, as on GitHub.
	rewrites: {
		'README.md': 'index.md',
		':path(.*)/README.md': ':path/index.md',
	},

	srcExclude: [ 'assets/**' ],

	// Outside docs/, which the docs build's own guards walk for pages: the site
	// writes a Markdown copy of every page, and they would be read twice.
	outDir: '../build/docs-site',
	cacheDir: '../build/docs-site-cache',

	// A few pages link to source files outside docs/, which exist on GitHub
	// but not on the site.
	ignoreDeadLinks: [ /^\.\.\/(\.\.\/)*(src|resources|bin|tests)\// ],

	markdown: {
		theme: { light: 'github-light', dark: 'github-dark' },
	},

	// vitepress-plugin-llms 1.15.0 drops the base from every link in a group
	// nested inside another group (resolveNestedSections() passes the parent's
	// empty `sectionBase` as the base), so `/modules/queue/job.md` loses
	// `/wp-toolkit/`. Put it back once the plugin has written its files.
	// For an agent that fetches a page: the same page in Markdown, which reads
	// in a fraction of the tokens its HTML takes.
	transformHead( { pageData } ) {
		const copy = markdownCopy( pageData.filePath );

		return copy ? [ [ 'link', { rel: 'alternate', type: 'text/markdown', href: BASE + copy } ] ] : [];
	},

	buildEnd( siteConfig ) {
		const file = join( siteConfig.outDir, 'llms.txt' );

		if ( ! existsSync( file ) ) {
			return;
		}

		// A link to this site whose path does not start with the base.
		const missing = new RegExp(
			'\\]\\(' + escape( SITE + '/' ) + '(?!' + escape( BASE.slice( 1 ) ) + ')',
			'g'
		);

		writeFileSync( file, readFileSync( file, 'utf8' ).replace( missing, '](' + SITE + BASE ) );
	},

	// llms.txt, llms-full.txt and a Markdown copy of every page, for an agent
	// reading the site rather than a person. for-agents.md is one of those
	// copies, and the "Ask your agent" menu points at it.
	vite: {
		plugins: [
			llmstxt( {
				domain: 'https://zestry-dev.github.io',
				description:
					'Build WordPress plugins where a file is a feature, with modules copied into your plugin under your own namespace.',
				details:
					'Helping someone build or maintain a WordPress plugin? Start with [For agents](https://zestry-dev.github.io/wp-toolkit/for-agents.md).',
			} ),
		],
	},

	themeConfig: {
		// Read by the version dropdown and banner (theme/versions.js).
		docsVersion: VERSION,
		docsRelease: RELEASE,
		docsSiteRoot: SITE_ROOT,

		// The Zestry icon; its navy centre turns cream on the dark scheme.
		logo: { light: '/logo.svg', dark: '/logo-dark.svg', alt: 'Zestry' },

		nav: [
			{ text: 'Guide', link: '/getting-started' },
			{ text: 'Commands', link: '/commands/' },
			{ text: 'Modules', link: '/modules/' },
			{ text: 'Kernel', link: '/kernel/' },
		],

		sidebar: [
			{
				text: 'Guide',
				items: GUIDE.map( ( name ) => {
					const file = join( ROOT, name + '.md' );

					return { text: title( file ), link: link( file ) };
				} ),
			},
			section( 'commands', 'Commands' ),
			section( 'modules', 'Modules' ),
			section( 'kernel', 'Kernel' ),
		],

		search: { provider: 'local' },
		outline: 'deep',

		socialLinks: [
			{ icon: 'github', link: 'https://github.com/zestry-dev/wp-toolkit' },
		],

		editLink: {
			// The page as it is in the release this build is of.
			pattern:
				'https://github.com/zestry-dev/wp-toolkit/blob/' +
				( RELEASE || 'main' ) +
				'/docs/:path',
			text: 'View the source of this page',
		},
	},
} );
