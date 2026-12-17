<script setup>
/**
 * "Ask your agent": hands the reader's question to their own AI app.
 *
 * On the home page and the first guides, the question is how the toolkit fits
 * their plugin, answered from for-agents.md. On every other page, the reader is
 * usually building with the toolkit already, so the agent reads that page's
 * Markdown copy and helps with it.
 *
 * Copying sends the whole brief, for a coding agent that may not fetch a URL.
 * Opening an app sends a short prompt pointing at the brief, since the whole
 * brief is too long for a URL.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useData, withBase } from 'vitepress';
import { markdownCopy } from './markdown-copy.js';

const props = defineProps( { compact: Boolean } );

const SITE = 'https://zestry-dev.github.io/wp-toolkit';
const BRIEF = SITE + '/for-agents.md';

const APPS = [
	{ name: 'Claude', url: 'https://claude.ai/new?q=' },
	{ name: 'ChatGPT', url: 'https://chatgpt.com/?q=' },
	{ name: 'Cursor', url: 'https://cursor.com/link/prompt?text=' },
	{ name: 'Grok', url: 'https://grok.com/?q=' },
];

const { page } = useData();
const open = ref( false );
const copied = ref( false );
const root = ref( null );

// The pages where a reader is still deciding, by their source path.
const DECIDING = [ 'README.md', 'getting-started.md', 'for-agents.md' ];

const deciding = computed( () => DECIDING.includes( page.value.filePath ) );

const title = computed( () => page.value.title || 'Zestry WP Toolkit' );

// The page's own Markdown copy, which the docs build publishes beside it.
const pageMarkdown = computed( () => SITE + '/' + markdownCopy( page.value.filePath ) );

const note = computed( () =>
	deciding.value
		? 'Note from the page I was on: "' +
		  title.value +
		  '". I am building or maintaining a WordPress plugin, and I want to' +
		  ' know how the Zestry WP Toolkit fits it and how I would start.'
		: 'Note from the page I was on: "' +
		  title.value +
		  '" (' +
		  pageMarkdown.value +
		  '). I build my WordPress plugin with the Zestry WP Toolkit. Help me' +
		  ' with what this page covers.'
);

// For an app that answers without fetching anything: what the toolkit is, in
// the facts an agent most often gets wrong when it guesses.
const FACTS =
	'In short: it is copied into the plugin under the plugin\'s own namespace,' +
	' so nothing ships as a runtime dependency. A file in a folder is a feature:' +
	' a REST route, an admin page, a WP-CLI command. One declaration gives each' +
	' input its schema, its check and its bound value. `wp zt init` sets up' +
	' PHPUnit, Jest and Playwright, and the result passes Plugin Check.';

function prompt() {
	if ( ! deciding.value ) {
		return (
			'Read ' +
			pageMarkdown.value +
			' and help me with it. ' +
			FACTS +
			' For anything the page does not cover, the full docs are at ' +
			SITE +
			'/llms.txt.\n\n' +
			note.value
		);
	}

	return (
		'Read ' +
		BRIEF +
		' and follow it. ' +
		FACTS +
		' If you cannot see my plugin, ask me once what it is and does.\n\n' +
		note.value
	);
}

function link( app ) {
	return app.url + encodeURIComponent( prompt() );
}

async function copy() {
	let text = prompt();

	try {
		const response = await fetch( withBase( deciding.value ? '/for-agents.md' : '/' + markdownCopy( page.value.filePath ) ) );

		if ( response.ok ) {
			text = note.value + '\n\n---\n\n' + ( await response.text() );
		}
	} catch {
		// Offline or blocked: the short prompt still points at the brief.
	}

	await navigator.clipboard.writeText( text );
	copied.value = true;
	setTimeout( () => ( copied.value = false ), 2000 );
}

function close( event ) {
	if ( root.value && ! root.value.contains( event.target ) ) {
		open.value = false;
	}
}

function escape( event ) {
	if ( 'Escape' === event.key ) {
		open.value = false;
	}
}

onMounted( () => {
	document.addEventListener( 'click', close );
	document.addEventListener( 'keydown', escape );
} );

onBeforeUnmount( () => {
	document.removeEventListener( 'click', close );
	document.removeEventListener( 'keydown', escape );
} );
</script>

<template>
	<div ref="root" class="ask-agent" :class="{ compact: props.compact }">
		<button
			type="button"
			class="trigger"
			:aria-expanded="open"
			aria-haspopup="menu"
			@click="open = ! open"
		>
			{{ props.compact ? 'Ask your agent' : deciding ? 'Ask your agent how it fits your plugin' : 'Ask your agent about this page' }}
			<span class="chevron" aria-hidden="true">{{ open ? '▴' : '▾' }}</span>
		</button>

		<div v-if="open" class="menu" role="menu">
			<p class="label">Ask an agent</p>
			<button type="button" role="menuitem" class="item" @click="copy">
				<span>{{ copied ? 'Copied' : deciding ? 'Copy the brief' : 'Copy this page' }}</span>
				<span class="hint">Claude Code, Codex</span>
			</button>
			<a
				v-for="app in APPS"
				:key="app.name"
				role="menuitem"
				class="item"
				:href="link( app )"
				target="_blank"
				rel="noopener"
			>
				<span>Open in {{ app.name }}</span>
			</a>
			<hr />
			<p class="label">Read it yourself</p>
			<a role="menuitem" class="item" :href="withBase( '/for-agents' )">
				<span>The brief</span>
			</a>
			<a role="menuitem" class="item" :href="withBase( '/getting-started' )">
				<span>Getting started</span>
			</a>
		</div>
	</div>
</template>

<style scoped>
.ask-agent {
	position: relative;
	display: inline-block;
}

.compact {
	display: flex;
	align-items: center;
	margin-left: 12px;
}

.trigger {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 6px 12px;
	border: 1px solid var( --vp-c-divider );
	border-radius: 8px;
	color: var( --vp-c-text-1 );
	font-size: 14px;
	font-weight: 500;
	white-space: nowrap;
	transition: border-color 0.2s;
}

.trigger:hover {
	border-color: var( --vp-c-brand-1 );
}

.chevron {
	font-size: 11px;
	color: var( --vp-c-text-2 );
}

.menu {
	position: absolute;
	top: calc( 100% + 8px );
	left: 0;
	z-index: 100;
	min-width: 280px;
	padding: 8px;
	border: 1px solid var( --vp-c-divider );
	border-radius: 12px;
	background: var( --vp-c-bg-elv );
	box-shadow: var( --vp-shadow-3 );
}

.compact .menu {
	right: 0;
	left: auto;
}

.label {
	margin: 4px 8px;
	color: var( --vp-c-text-2 );
	font-size: 12px;
	line-height: 1.5;
}

.item {
	display: flex;
	justify-content: space-between;
	gap: 16px;
	width: 100%;
	padding: 6px 8px;
	border-radius: 6px;
	color: var( --vp-c-text-1 );
	font-size: 14px;
	line-height: 1.6;
	text-align: left;
	text-decoration: none;
}

.item:hover {
	background: var( --vp-c-default-soft );
}

.hint {
	color: var( --vp-c-text-3 );
	font-size: 12px;
}

hr {
	margin: 8px 0;
	border: 0;
	border-top: 1px solid var( --vp-c-divider );
}

/* Below 960px the top bar has no room for it; the home page keeps the full
   button. */
@media ( max-width: 959px ) {
	.compact {
		display: none;
	}
}
</style>
