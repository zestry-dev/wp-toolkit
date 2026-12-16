<?php

/**
 * DevTools: the instructions an agent finds in a consuming plugin
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Modules\Path;

/**
 * Renders the `AGENTS.md` that `wp zt init` leaves in a consuming plugin.
 *
 * An agent opening a plugin built this way sees three things:
 *
 * - A `lib/Core/` it did not write.
 * - A `bootstrap.php` whose entries look optional.
 * - A `resources/commands/` directory that registers nothing visible.
 *
 * The conventions that explain these are in this toolkit's documentation, which
 * is not in that repository. An agent then has to infer them or go looking, and
 * inference gets the load-bearing ones wrong:
 *
 * - Listing a module is what builds it.
 * - A dependency is reached with `with()` and nothing else.
 * - A filename is an identifier.
 *
 * So the rules travel with the plugin. The file holds {@see
 * \Zestry\WPToolkit\DevTools\AgentInstructions::RULES_PAGE} as written, not
 * summarised and not restated.
 *
 * They are the rules a person reads on the documentation site. The file strips
 * their citations, because the cited pages are not in your plugin either.
 *
 * A second wording would be a second text to keep true. That is the failure
 * this file exists to avoid.
 *
 * **The file does not describe the plugin.** Which modules are installed or
 * declared, and what each directory holds, change every time someone runs
 * `wp zt add`. A file written once at `init` would drift at once.
 *
 * The file points at `wp zt describe --format=json`, which answers from the
 * plugin itself, instead of copying its output.
 */
class AgentInstructions extends Module {

	/**
	 * The page the rules are read from, relative to this package's root.
	 *
	 * @var string
	 */
	public const RULES_PAGE = 'docs/rules.md';

	/**
	 * The `AGENTS.md` for a plugin.
	 *
	 * @param array{namespace: string, root: string, text_domain?: string|null} $config The project's zestry.json.
	 * @return string
	 * @throws \RuntimeException When the rules page cannot be read.
	 */
	public function render( array $config ): string {
		$root      = \trim( $config['root'], '/\\' );
		$namespace = \rtrim( $config['namespace'], '\\' );

		$lines = array(
			'# Working in this plugin',
			'',
			\sprintf(
				'Built with [wp-toolkit](https://github.com/zestry-dev/wp-toolkit). Namespace `%s`, source in `%s/`,'
					. ' text domain `%s`.',
				$namespace,
				$root,
				$config['text_domain'] ?? '(none)'
			),
			'',
			\sprintf(
				'Everything under `%1$s/%2$s/` came from the toolkit and `wp zt update` may replace it.'
					. ' Everything else in `%1$s/` is yours and no command touches it.',
				$root,
				Copier::COPIED_SEGMENT
			),
			'',
			'## Before you change anything',
			'',
			'Run `wp zt describe --format=json` from this directory. It reports every module, whether'
				. ' each is installed and declared, the directory it reads, the base class a file there'
				. ' must return, and the `wp zt make` that writes one.',
			'',
			'It is derived from this plugin rather than written down, so it cannot be out of date.'
				. ' Nothing about which features this plugin has is repeated below, for that reason.',
			'',
			'## Rules',
			'',
			'These do not change. The rest is discoverable; these are not.',
			'',
		);

		$lines = \array_merge( $lines, $this->get_rules() );

		$lines[] = '';
		$lines[] = '## Doing the work';
		$lines[] = '';
		$lines[] = '- `wp zt make <type> <name>` writes a working file into the directory its module discovers.'
			. ' Run `wp zt make` to list the types.';
		$lines[] = '- `wp zt add <name>` copies a module in and declares it in `bootstrap.php`.';
		$lines[] = '- `wp zt doctor` reports the wiring mistakes that raise no error. Run it after changing'
			. ' `bootstrap.php` or adding a module by hand.';

		return \implode( "\n", $lines ) . "\n";
	}

	/**
	 * The `.claude/CLAUDE.md` for a plugin.
	 *
	 * A pointer, not a copy. Claude Code reads `CLAUDE.md` and most other
	 * tools read `AGENTS.md`. Two files with the same text would drift, so
	 * this one is three lines long.
	 *
	 * @return string
	 */
	public function render_pointer(): string {
		return \implode(
			"\n",
			array(
				'# Working in this plugin',
				'',
				'See [AGENTS.md](../AGENTS.md). It is generated from the toolkit\'s own rules,'
					. ' so edit that file rather than duplicating it here.',
				'',
			)
		);
	}

	/**
	 * Every rule on the rules page as a bulleted list, stripped of its citations.
	 *
	 * The page's shape is a contract, checked by `zestry_check_rules_page()` in
	 * the docs build. A rule is a numbered list item and its statement is the
	 * leading `**bold**`. A trailing run of markdown links after an em dash is
	 * the citation list.
	 *
	 * Those links point at pages that do not exist in a consuming plugin, so
	 * the method removes them. The regex anchors to the end of the line, so an
	 * em dash inside a rule stays.
	 *
	 * Section headings are kept, because they group the rules.
	 *
	 * @return string[]
	 * @throws \RuntimeException When the rules page cannot be read.
	 */
	private function get_rules(): array {
		$page = $this->with( Path::class )->get_plugin_path( self::RULES_PAGE );

		if ( ! \is_file( $page ) ) {
			throw new \RuntimeException( 'Cannot read the rules to render: ' . \esc_html( $page ) );
		}

		$rules = array();
		$seen  = false;

		foreach ( \explode( "\n", (string) \file_get_contents( $page ) ) as $line ) {
			// Everything before the first rule is the page's own introduction,
			// and everything after the last is its "see also".
			if ( \str_starts_with( $line, '## ' ) ) {
				if ( $seen && 'See also' === \substr( $line, 3 ) ) {
					break;
				}

				$rules[] = '### ' . \substr( $line, 3 );
				$rules[] = '';

				continue;
			}

			if ( 1 !== \preg_match( '/^\d+\.\s+(.*)$/', $line, $match ) ) {
				continue;
			}

			$seen    = true;
			$rules[] = '- ' . $this->strip_citations( $match[1] );
		}

		if ( array() === $rules ) {
			throw new \RuntimeException( 'The rules page has no rules on it: ' . \esc_html( $page ) );
		}

		return $rules;
	}

	/**
	 * A rule with nothing left in it that points at a page.
	 *
	 * Two passes, because the links come in two shapes. The trailing run after
	 * an em dash is the citation list, and the method removes all of it. The regex
	 * anchors to the end of the line, so an em dash inside a rule's own sentence stays.
	 *
	 * A link can also sit mid-sentence, as in the rule about the copied tree that
	 * names `wp zt update` and `wp zt add --force`. The method keeps the text of
	 * such a link and drops the target, since the words are the rule.
	 *
	 * Every target is a documentation page, and a consuming plugin has none of
	 * them. A link to a missing page looks worth following and is not.
	 *
	 * @param string $rule One rule's text.
	 * @return string
	 */
	private function strip_citations( string $rule ): string {
		$rule = (string) \preg_replace( '/\s+—\s+(?:\[[^\]]+\]\([^)]+\)(?:\s*·\s*)?)+$/u', '', $rule );

		return \rtrim( (string) \preg_replace( '/\[([^\]]+)\]\([^)]+\)/', '$1', $rule ) );
	}
}
