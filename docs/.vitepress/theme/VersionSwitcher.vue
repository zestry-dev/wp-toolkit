<script setup>
/**
 * The version dropdown in the top bar. Lists every published minor version and
 * opens the page you are on in the one you pick.
 *
 * Hidden where there is no list to show: a local `docs:dev`, or a build that is
 * not a release.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useVersions } from './versions.js';

const { list, version, go } = useVersions();
const open = ref( false );
const root = ref( null );

const latest = computed( () => version.value === list.value?.latest );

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
	<div v-if="list && version" ref="root" class="version-switcher">
		<button
			type="button"
			class="trigger"
			:aria-expanded="open"
			aria-haspopup="menu"
			aria-label="Documentation version"
			@click="open = ! open"
		>
			<span>{{ version }}<span v-if="latest" class="latest">&nbsp;(latest)</span></span>
			<span class="chevron" aria-hidden="true">{{ open ? '▴' : '▾' }}</span>
		</button>

		<div v-if="open" class="menu" role="menu">
			<p class="label">Documentation for</p>
			<button
				v-for="entry in list.versions"
				:key="entry.version"
				type="button"
				role="menuitem"
				class="item"
				:class="{ current: entry.version === version }"
				:aria-current="entry.version === version ? 'page' : null"
				:title="entry.release"
				@click="go( entry.version )"
			>
				<span>{{ entry.version }}</span>
				<span v-if="entry.version === list.latest" class="hint">latest</span>
			</button>
		</div>
	</div>
</template>

<style scoped>
.version-switcher {
	position: relative;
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

/* Below 960px the bar is full: with the full label it ran off the screen, and
   the page scrolled sideways on phones and tablets. */
@media ( max-width: 959px ) {
	.version-switcher {
		margin-left: 8px;
	}

	.trigger {
		padding: 4px 8px;
	}

	.latest {
		display: none;
	}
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
	right: 0;
	z-index: 100;
	min-width: 200px;
	padding: 8px;
	border: 1px solid var( --vp-c-divider );
	border-radius: 12px;
	background: var( --vp-c-bg-elv );
	box-shadow: var( --vp-shadow-3 );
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
}

.item:hover {
	background: var( --vp-c-default-soft );
}

.item.current {
	color: var( --vp-c-brand-1 );
	font-weight: 600;
}

.hint {
	color: var( --vp-c-text-3 );
	font-size: 12px;
}
</style>
