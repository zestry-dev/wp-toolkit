<?php

/**
 * DevTools API: KernelDevTools class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Tools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\DevTools\Make\MakeAbstract;
use Zestry\WPToolkit\DevTools\Make\MakeActivation;
use Zestry\WPToolkit\DevTools\Make\MakeDevTools;
use Zestry\WPToolkit\DevTools\Make\MakeLayer;
use Zestry\WPToolkit\DevTools\Make\MakeModule;
use Zestry\WPToolkit\DevTools\Make\MakeTest;
use Zestry\WPToolkit\DevTools\Make\MakeUpdateHandler;

/**
 * The development tooling of the kernel: modules, activation and tests.
 */
class KernelDevTools extends ModuleDevTools {

	/**
	 * The `wp zt make` types the kernel owns.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeModule::class, MakeAbstract::class, MakeActivation::class, MakeUpdateHandler::class, MakeTest::class, MakeDevTools::class, MakeLayer::class );
	}
}
