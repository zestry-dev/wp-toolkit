<script setup>
/**
 * Above every page of a version that is not the latest, saying so and linking
 * to the same page in the latest one. It reads the published list at runtime,
 * so a release's pages start showing it the day a newer one is published.
 */
import { computed } from 'vue';
import { useVersions } from './versions.js';

const { list, version, release, go } = useVersions();

const shown = computed( () => list.value && version.value && version.value !== list.value.latest );
</script>

<template>
	<div v-if="shown" class="version-banner" role="note">
		These docs are for <strong>{{ version }}</strong> ({{ release }}).
		The latest version is {{ list.latest }}:
		<a href="#" @click.prevent="go( list.latest )">read this page there</a>.
	</div>
</template>

<style scoped>
.version-banner {
	margin-bottom: 24px;
	padding: 12px 16px;
	border: 1px solid var( --vp-c-warning-2 );
	border-radius: 8px;
	background: var( --vp-c-warning-soft );
	color: var( --vp-c-text-1 );
	font-size: 14px;
	line-height: 1.6;
}

.version-banner a {
	color: var( --vp-c-brand-1 );
	font-weight: 500;
}
</style>
