/**
 * Where the docs build publishes a page's Markdown copy, for an agent.
 *
 * vitepress-plugin-llms names a top-level section's README after its folder
 * (`modules/README.md` becomes `modules.md`) and keeps every other path. The
 * home page has no copy: llms.txt stands in for it.
 *
 * @param {string} filePath The page's source path, such as `modules/queue/README.md`.
 * @return {string|null} The copy's path under the site base, or null for the home page.
 */
export function markdownCopy( filePath ) {
	if ( 'README.md' === filePath ) {
		return null;
	}

	const section = filePath.match( /^([^/]+)\/README\.md$/ );

	return section ? section[ 1 ] + '.md' : filePath;
}
