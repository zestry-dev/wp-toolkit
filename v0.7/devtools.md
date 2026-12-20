---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/devtools.md
---
# Tooling for your own modules

The `wp zt` commands know the toolkit's modules. [`wp zt describe`](commands/describe.md) lists the routes, pages and schedules a plugin registered. [`wp zt doctor`](commands/doctor.md) reports a cron event whose file is gone.

Your own modules can tell the commands the same things. Each one gets a **DevTools class**, and a map file names it. Neither ships in the release zip.

## What a DevTools class answers

A DevTools class extends `ModuleDevTools` and answers up to three questions. Leave out any it has no answer to.

| Method | Read by | Returns |
|---|---|---|
| `get_registrations( $module )` | `wp zt describe registrations` | one row per name the module registered |
| `get_problems( $module )` | `wp zt doctor` | one row per thing that fails silently on this site |
| `get_make_commands()` | `wp zt make` | the `make` types the module adds |

`$module` is your plugin's live instance of the module. The commands read it from the running plugin, so run them where the plugin is active.

`describe` names your module by its path under your namespace: `Modules\Installs\Reports` is `installs/reports`. Pass that to `--module`.

## Write one

Say the plugin has a `Reports` module, written with [`wp zt make module Reports`](commands/make-module.md). Generate its tooling:

```bash
wp zt make devtools Reports
composer dump-autoload
```

For a new module, `wp zt make module Reports --with-devtools` writes both at once.

[`wp zt make devtools`](commands/make-devtools.md) writes `dev-tools/Modules/ReportsDevTools.php`. The tooling mirrors the module's class, so `Modules\Installs\Reports` and `Modules\Activation\Reports` each get their own. The command also does three things, each only when missing:

* It maps the module to the class in `.dev-tools.config.php`.
* It adds `dev-tools/` to `autoload-dev` in `composer.json`.
* It adds `/dev-tools` and `/.dev-tools.config.php` to `.distignore`. With no `.distignore`, it prints a reminder.

Then fill in the methods:

```php
final class ReportsDevTools extends ModuleDevTools {

	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_reports() as $name => $report ) {
			$rows[] = $this->row( 'report', $name, $report->recurrence(), $this->get_file_of( $report ) );
		}

		return $rows;
	}

	public function get_problems( object $module ): array {
		$problems = array();

		foreach ( $module->get_discovered_reports() as $name => $report ) {
			if ( array() === $report->recipients() ) {
				$problems[] = $this->problem( "The report $name has no recipients.", 'It runs and sends nothing. Add one in recipients().' );
			}
		}

		return $problems;
	}

	public function get_make_commands(): array {
		return array( MakeReport::class );
	}
}
```

Two helpers build the rows:

* `row( $kind, $name, $detail, $file )` is one registration. Pass the file it came from, and `describe` names its [layer](kernel/layers.md).
* `problem( $title, $detail, $where )` is one problem. The title names what is wrong. The detail says what it causes and what to do.

`get_file_of( $instance )` returns the file a discovered instance was declared in.

## The map

`.dev-tools.config.php` sits at the plugin's root:

```php
return array(
	'modules' => array(
		\Acme\Plugin\Modules\Reports::class => \Acme\Plugin\DevTools\Modules\ReportsDevTools::class,
	),
);
```

Key each entry by the module's class, as your plugin names it. `make devtools` never changes an entry that is already there. If the module maps to another class, it warns and leaves the entry.

To change the tooling of a toolkit module, give its copied class in full: `wp zt make devtools 'Acme\Plugin\Core\Modules\RestApi\RestApi'`. Your class extends the toolkit's tooling, so its rows, checks and `make` types stay until you change them.

## A `make` type of your own

A `make` type is a class extending `MakeCommand`. Its `handle()` docblock is what `wp help` prints:

```php
final class MakeReport extends MakeCommand {

	/**
	 * Generate a report.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The report's name. Becomes `resources/reports/{name}.php`.
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public static function get_type(): string {
		return 'report';
	}

	protected function get_stub(): string {
		return __DIR__ . '/stubs/report.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/reports';
	}
}
```

The stub is the file to write, with `{{namespace}}`, `{{name}}`, `{{title}}` and `{{text_domain}}` filled in. Add placeholders of your own by overriding `get_extra_values()`.

A type takes `--layer` once its docblock lists `[--layer=<name>]` under `## OPTIONS`, as WP-CLI reads the flags from there. A type that writes nothing a layer holds returns `false` from `supports_layers()`.

Run `wp zt make` from inside the plugin, and `report` is among its types. `report weekly` writes `resources/reports/weekly.php`. If two types share a word, `wp` warns and names both classes. It then registers only the toolkit's types until you rename one.

> \[!NOTE]
> A broken `.dev-tools.config.php` never stops `wp`. The command warns, and the toolkit's own `make` types stay available.
