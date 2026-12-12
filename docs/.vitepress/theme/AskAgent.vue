<script setup>
/**
 * "Ask your agent": hands for-agents.md to the reader's own AI app, with a note
 * naming the page they were on, so the agent answers whether the toolkit fits
 * their plugin instead of the reader working it out from the pages.
 *
 * Copying sends the whole brief, for a coding agent that may not fetch a URL.
 * Opening an app sends a short prompt pointing at the brief, since the whole
 * brief is too long for a URL.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useData, withBase } from 'vitepress';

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

const note = computed( () => {
	const path = page.value.relativePath
		.replace( /(^|\/)README\.md$/, '$1' )
		.replace( /(^|\/)index\.md$/, '$1' )
		.replace( /\.md$/, '' );

	return (
		'Note from the page I was on: "' +
		( page.value.title || 'Zestry WP Toolkit' ) +
		'" (' +
		SITE +
		'/' +
		path +
		'). I want to know whether the Zestry WP Toolkit is right for my' +
		' WordPress plugin and how I would start. Say plainly if it is not a fit.'
	);
} );

// For an app that answers without fetching the brief: the facts it most
// often gets wrong when it guesses.
const FACTS =
	'In short: it is copied into the plugin under the plugin\'s own namespace' +
	' and is not a runtime dependency; it is pre-1.0.';

function prompt() {
	return (
		'Read ' +
		BRIEF +
		' and follow it. ' +
		FACTS +
		' If you cannot see my plugin, ask me what you need to know once,' +
		' then give a verdict: yes, not yet, or no.\n\n' +
		note.value
	);
}

function link( app ) {
	return app.url + encodeURIComponent( prompt() );
}

async function copy() {
	let text = prompt();

	try {
		const response = await fetch( withBase( '/for-agents.md' ) );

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
			{{ props.compact ? 'Ask your agent' : 'Not sure it fits? Ask your agent' }}
			<span class="chevron" aria-hidden="true">{{ open ? '▴' : '▾' }}</span>
		</button>

		<div v-if="open" class="menu" role="menu">
			<p class="label">Ask an agent</p>
			<button type="button" role="menuitem" class="item" @click="copy">
				<span>{{ copied ? 'Copied' : 'Copy the brief' }}</span>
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
