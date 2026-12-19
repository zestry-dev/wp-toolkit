<?php

/**
 * DevTools: sample values for `stubs/devtools.php.stub`.
 */

declare( strict_types=1 );

/*
 * The tooling of a `Reports` module of the plugin's own, as
 * `wp zt make devtools Reports` writes it.
 */
return array(
	'{{class_name}}'          => 'ReportsDevTools',
	'{{class_namespace}}'     => 'Acme\\Plugin\\DevTools',
	'{{module_class}}'        => 'Acme\\Plugin\\Modules\\Reports',
	'{{module_short}}'        => 'Reports',
	'{{parent_import}}'       => 'Zestry\\WPToolkit\\DevTools\\Abstracts\\ModuleDevTools',
	'{{parent_short}}'        => 'ModuleDevTools',
	'{{registrations_value}}' => 'array()',
	'{{problems_value}}'      => 'array()',
	'{{make_value}}'          => 'array()',
);
