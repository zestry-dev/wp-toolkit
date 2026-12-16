<?php

/**
 * DevTools: sample values for `stubs/module.php.stub`.
 */

declare( strict_types=1 );

/*
 * What `--bootable` decides. The page shows that form, since the flag is the
 * interesting half: a module without it is the same file minus the interface,
 * the import and the method, and the command's own page says so.
 */
return array(
	'{{bootable_import}}' => "use Acme\\Plugin\\Core\\Kernel\\Contracts\\Bootable;\n",
	'{{bootable_clause}}' => ' implements Bootable',
	'{{bootable_body}}'   => implode(
		"\n",
		array(
			"\t/**",
			"\t * Runs once, when the hook this module is listed under in bootstrap.php fires.",
			"\t *",
			"\t * Under the plugin's loaded hook it runs before init when the entry file calls",
			"\t * run() as it loads, except on the activation request. Bind hooks here, and",
			"\t * register post types and the like under init or with on_wp_init().",
			"\t *",
			"\t * @return void",
			"\t */",
			"\tpublic function on_boot(): void {",
			"\t\t// add_shortcode( 'example', array( \$this, 'render' ) );",
			"\t}",
		)
	),
);
