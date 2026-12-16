<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Modules\Validation\Each;
use Zestry\WPToolkit\Modules\Validation\Keys;
use Zestry\WPToolkit\Modules\Validation\ListOf;
use Zestry\WPToolkit\Modules\Validation\MapOf;
use Zestry\WPToolkit\Modules\Validation\Rule;
use Zestry\WPToolkit\Modules\Validation\Rules\Pattern;
use Zestry\WPToolkit\Modules\Validation\Rules\Range;
use Zestry\WPToolkit\Modules\Validation\Rules\Sanitize;
use Zestry\WPToolkit\Modules\Validation\Structure;
use Zestry\WPToolkit\Modules\Validation\Validation;
use Zestry\WPToolkit\Tests\Support\TestCase;

final class StatedSchemaSkin extends Structure {

	#[MapOf( 'mixed' )]
	public array $skin = array();
}

final class StatedSchemaLabels extends Structure {

	#[MapOf( 'string' )]
	public array $labels = array();
}

final class StatedSchemaScores extends Structure {

	#[MapOf( 'int' ), Keys( new Pattern( '^[a-z]+$' ) ), Each( new Range( 0, 10 ) )]
	public array $scores = array();
}

final class StatedSchemaLowercased extends Structure {

	#[MapOf( 'int' ), Keys( new Sanitize( 'strtolower' ) )]
	public array $scores = array();
}

final class StatedSchemaNumbers extends Structure {

	#[MapOf( 'float' )]
	public array $sizes = array();
}

final class StatedSchemaRuledAnything extends Structure {

	#[MapOf( 'mixed' ), Each( new Rule( check: array( ValidationStatedSchemaTest::class, 'refuse_blocked' ), sanitize: array( ValidationStatedSchemaTest::class, 'shout' ) ) )]
	public array $meta = array();
}

final class StatedSchemaLists extends Structure {

	#[ListOf( 'mixed' )]
	public array $items = array();

	#[ListOf( 'int' )]
	public array $ids = array();
}

/**
 * A schema stated over a map or a list -- from a route's `args()`, an
 * ability's `input_schema()`, or the overrides `validate()` takes -- is
 * enforced below its top level, the way `rest_validate_value_from_schema()`
 * enforces it.
 *
 * @covers \Zestry\WPToolkit\Modules\Validation\Validation
 */
final class ValidationStatedSchemaTest extends TestCase {

	/**
	 * A skin's shape: two named keys, one required, nothing else.
	 */
	private const SKIN = array(
		'properties' => array(
			'skin' => array(
				'type'                 => 'object',
				'properties'           => array(
					'name'     => array( 'type' => 'string' ),
					'manifest' => array(
						'type'                 => 'object',
						'properties'           => array( 'version' => array( 'type' => 'integer' ) ),
						'additionalProperties' => false,
					),
				),
				'required'             => array( 'name' ),
				'additionalProperties' => false,
			),
		),
	);

	private function validation(): Validation {
		return $this->plugin->get( Validation::class );
	}

	public function test_a_key_the_map_does_not_name_is_refused(): void {
		$errors = $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'name' => 'Dark', 'foo' => 1 ) ), self::SKIN );

		$this->assertSame( array( 'skin.foo' => 'skin.foo is not a valid property.' ), $errors );
	}

	public function test_a_key_the_map_requires_must_be_present(): void {
		$errors = $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'manifest' => array( 'version' => 1 ) ) ), self::SKIN );

		$this->assertSame( array( 'skin.name' => 'skin.name is required.' ), $errors );
	}

	public function test_a_named_key_of_the_wrong_type_is_refused(): void {
		$errors = $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'name' => array( 'Dark' ) ) ), self::SKIN );

		$this->assertSame( array( 'skin.name' ), array_keys( $errors ) );
		$this->assertStringContainsString( 'is not of type string', $errors['skin.name'] );
	}

	/**
	 * Every problem in the map is reported, each where it is.
	 */
	public function test_every_entry_problem_is_reported_at_once(): void {
		$errors = $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'foo' => 1, 'manifest' => 'x' ) ), self::SKIN );

		$this->assertEqualsCanonicalizing( array( 'skin.foo', 'skin.manifest', 'skin.name' ), array_keys( $errors ) );
	}

	/**
	 * Inside an entry declared as anything, WordPress checks the stated schema,
	 * so `skin.manifest.foo` is refused too -- named in core's own way.
	 */
	public function test_a_key_refused_inside_an_entry_is_reported(): void {
		$errors = $this->validation()->validate(
			StatedSchemaSkin::class,
			array(
				'skin' => array(
					'name'     => 'Dark',
					'manifest' => array( 'foo' => 1 ),
				),
			),
			self::SKIN
		);

		$this->assertSame( array( 'skin.manifest' ), array_keys( $errors ) );
		$this->assertStringContainsString( 'foo', $errors['skin.manifest'] );
	}

	public function test_a_valid_value_is_built_unchanged(): void {
		$skin  = array(
			'name'     => 'Dark',
			'manifest' => array( 'version' => 2 ),
		);
		$built = $this->validation()->parse( StatedSchemaSkin::class, array( 'skin' => $skin ), self::SKIN );

		$this->assertSame( $skin, $built->skin );
	}

	/**
	 * Each key takes the schema of the first pattern it matches, and a key
	 * matching none falls to `additionalProperties`.
	 */
	public function test_each_key_takes_the_schema_of_the_pattern_it_matches(): void {
		$overrides = array(
			'properties' => array(
				'skin' => array(
					'patternProperties'    => array(
						'^n_' => array( 'type' => 'integer' ),
						'^s_' => array( 'type' => 'string' ),
					),
					'additionalProperties' => array( 'type' => 'boolean' ),
				),
			),
		);

		$valid = array(
			'n_size'  => 4,
			's_color' => 'red',
			'dark'    => true,
		);

		$this->assertSame( array(), $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => $valid ), $overrides ) );

		$errors = $this->validation()->validate(
			StatedSchemaSkin::class,
			array(
				'skin' => array(
					'n_size'  => 'big',
					's_color' => 7,
					'dark'    => 'yes',
				),
			),
			$overrides
		);

		$this->assertStringContainsString( 'is not of type integer', $errors['skin.n_size'] ?? '' );
		$this->assertStringContainsString( 'is not of type string', $errors['skin.s_color'] ?? '' );
		$this->assertStringContainsString( 'is not of type boolean', $errors['skin.dark'] ?? '' );
	}

	/**
	 * As WordPress does it: of two patterns a key matches, the first decides.
	 */
	public function test_the_first_matching_pattern_decides(): void {
		$overrides = array(
			'properties' => array(
				'skin' => array(
					'patternProperties'    => array(
						'^a' => array( 'type' => 'integer' ),
						'b$' => array( 'type' => 'string' ),
					),
					'additionalProperties' => false,
				),
			),
		);

		$this->assertSame( array(), $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'ab' => 1 ) ), $overrides ) );
		$this->assertArrayHasKey( 'skin.ab', $this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'ab' => 'x' ) ), $overrides ) );
		$this->assertSame(
			array( 'skin.zz' => 'skin.zz is not a valid property.' ),
			$this->validation()->validate( StatedSchemaSkin::class, array( 'skin' => array( 'zz' => 1 ) ), $overrides )
		);
	}

	public function test_an_error_three_levels_into_an_entry_is_reported(): void {
		$overrides = array(
			'properties' => array(
				'skin' => array(
					'properties' => array(
						'config' => array(
							'type'       => 'object',
							'properties' => array(
								'a' => array(
									'type'       => 'object',
									'properties' => array(
										'b' => array(
											'type'       => 'object',
											'properties' => array( 'c' => array( 'type' => 'integer' ) ),
										),
									),
								),
							),
						),
					),
				),
			),
		);

		$deep = array( 'skin' => array( 'config' => array( 'a' => array( 'b' => array( 'c' => 'x' ) ) ) ) );

		$errors = $this->validation()->validate( StatedSchemaSkin::class, $deep, $overrides );

		$this->assertSame( array( 'skin.config' ), array_keys( $errors ) );
		$this->assertStringContainsString( 'skin.config[a][b][c] is not of type integer', $errors['skin.config'] );

		$deep['skin']['config']['a']['b']['c'] = 3;
		$this->assertSame( array(), $this->validation()->validate( StatedSchemaSkin::class, $deep, $overrides ) );
	}

	public function test_a_map_of_anything_with_no_stated_schema_accepts_anything(): void {
		$skin = array(
			'a' => 1,
			'b' => array( 1, 'x' ),
			'c' => array( 'd' => array( 'e' => null ) ),
			'f' => '5',
		);

		$this->assertSame( $skin, $this->validation()->parse( StatedSchemaSkin::class, array( 'skin' => $skin ) )->skin );
	}

	/**
	 * A value declared as anything is checked against its stated schema, and
	 * kept as sent: no format rewrites its text, and `"5"` stays a string.
	 */
	public function test_an_entry_declared_as_anything_is_checked_and_not_cleaned(): void {
		$overrides = array(
			'properties' => array(
				'skin' => array(
					'properties' => array(
						'size'  => array( 'type' => 'integer' ),
						'label' => array(
							'type'   => 'string',
							'format' => 'text-field',
						),
					),
				),
			),
		);

		$skin = array(
			'size'  => '5',
			'label' => '<b>Dark</b>',
		);

		$this->assertSame( $skin, $this->validation()->parse( StatedSchemaSkin::class, array( 'skin' => $skin ), $overrides )->skin );
	}

	/**
	 * A schema stated for one key narrows the declared type rather than
	 * replacing it, and needs no `type` of its own.
	 */
	public function test_a_named_key_keeps_the_type_the_map_declares(): void {
		$overrides = array(
			'properties' => array(
				'labels' => array(
					'properties' => array( 'a' => array( 'maxLength' => 3 ) ),
				),
			),
		);

		$this->assertStringContainsString(
			'is not of type string',
			$this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array( 'a' => 5 ) ), $overrides )['labels.a'] ?? ''
		);
		$this->assertStringContainsString(
			'must be at most 3 characters long',
			$this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array( 'a' => 'abcd' ) ), $overrides )['labels.a'] ?? ''
		);
		$this->assertSame(
			array(
				'a' => 'abc',
				'b' => 'anything',
			),
			$this->validation()->parse( StatedSchemaLabels::class, array( 'labels' => array( 'a' => 'abc', 'b' => 'anything' ) ), $overrides )->labels
		);
	}

	public function test_a_map_counts_its_entries(): void {
		$overrides = array(
			'properties' => array(
				'labels' => array(
					'minProperties' => 1,
					'maxProperties' => 2,
				),
			),
		);

		$this->assertArrayHasKey( 'labels', $this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array() ), $overrides ) );
		$this->assertArrayHasKey( 'labels', $this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array( 'a' => 'x', 'b' => 'y', 'c' => 'z' ) ), $overrides ) );
		$this->assertSame( array(), $this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array( 'a' => 'x' ) ), $overrides ) );
	}

	/**
	 * A key rule still runs first and refuses in its own words, the pattern it
	 * states still picks the entry's schema, and a stated key narrows the rest.
	 */
	public function test_key_rules_run_before_the_entry_schema(): void {
		$overrides = array(
			'properties' => array(
				'scores' => array(
					'properties' => array( 'speed' => array( 'maximum' => 5 ) ),
				),
			),
		);

		$errors = $this->validation()->validate(
			StatedSchemaScores::class,
			array(
				'scores' => array(
					'Bad'   => 1,
					'speed' => 7,
					'grace' => 11,
				),
			),
			$overrides
		);

		$this->assertEqualsCanonicalizing( array( "scores.Bad", 'scores.speed', 'scores.grace' ), array_keys( $errors ) );
		$this->assertStringNotContainsString( 'not a valid property', $errors['scores.Bad'] );
		$this->assertStringContainsString( '5', $errors['scores.speed'] );
		$this->assertStringContainsString( '10', $errors['scores.grace'] );
	}

	public function test_a_list_of_anything_checks_each_item_against_its_stated_schema(): void {
		$overrides = array(
			'properties' => array(
				'items' => array(
					'items' => array(
						'type'       => 'object',
						'properties' => array( 'id' => array( 'type' => 'integer' ) ),
						'required'   => array( 'id' ),
					),
				),
			),
		);

		$errors = $this->validation()->validate( StatedSchemaLists::class, array( 'items' => array( array( 'id' => 1 ), array( 'name' => 'x' ) ) ), $overrides );

		$this->assertSame( array( 'items[1]' ), array_keys( $errors ) );
		$this->assertStringContainsString( 'id is a required property', $errors['items[1]'] );

		$items = array( array( 'id' => 1 ), array( 'id' => '2' ) );
		$this->assertSame( $items, $this->validation()->parse( StatedSchemaLists::class, array( 'items' => $items ), $overrides )->items, 'Kept as sent.' );
	}

	public function test_a_list_counts_its_items_and_refuses_repeats(): void {
		$overrides = array(
			'properties' => array(
				'ids' => array(
					'minItems'    => 1,
					'uniqueItems' => true,
				),
			),
		);

		$this->assertArrayHasKey( 'ids', $this->validation()->validate( StatedSchemaLists::class, array( 'ids' => array() ), $overrides ) );
		$this->assertArrayHasKey( 'ids', $this->validation()->validate( StatedSchemaLists::class, array( 'ids' => array( 1, 1 ) ), $overrides ) );
		$this->assertSame( array(), $this->validation()->validate( StatedSchemaLists::class, array( 'ids' => array( 1, 2 ) ), $overrides ) );
	}

	public function test_a_list_of_anything_with_no_stated_schema_accepts_anything(): void {
		$items = array( 1, 'a', array( 'b' => true ), null );

		$this->assertSame( $items, $this->validation()->parse( StatedSchemaLists::class, array( 'items' => $items ) )->items );
	}

	/**
	 * A pattern stated over a map whose key rules state one of their own is
	 * still tried: every key matches the key rules' pattern, so it goes last.
	 */
	public function test_a_stated_pattern_applies_beside_a_key_rule(): void {
		$overrides = array(
			'properties' => array(
				'scores' => array(
					'patternProperties' => array( '^s' => array( 'maximum' => 3 ) ),
				),
			),
		);

		$errors = $this->validation()->validate( StatedSchemaScores::class, array( 'scores' => array( 'size' => 9 ) ), $overrides );

		$this->assertSame( array( 'scores.size' ), array_keys( $errors ) );
		$this->assertStringContainsString( '3', $errors['scores.size'] );
		$this->assertSame(
			array(),
			$this->validation()->validate( StatedSchemaScores::class, array( 'scores' => array( 'size' => 3, 'grace' => 9 ) ), $overrides ),
			'A key the stated pattern misses keeps the declared schema.'
		);
	}

	/**
	 * A key is matched as its key rules leave it, which is the key handle() sees.
	 */
	public function test_a_key_is_matched_once_cleaned(): void {
		$overrides = array(
			'properties' => array(
				'scores' => array(
					'properties'           => array( 'speed' => array( 'maximum' => 5 ) ),
					'required'             => array( 'speed' ),
					'additionalProperties' => false,
				),
			),
		);

		$this->assertSame(
			array( 'speed' => 3 ),
			$this->validation()->parse( StatedSchemaLowercased::class, array( 'scores' => array( 'Speed' => 3 ) ), $overrides )->scores
		);

		$errors = $this->validation()->validate( StatedSchemaLowercased::class, array( 'scores' => array( 'Speed' => 7 ) ), $overrides );

		$this->assertSame( array( 'scores.Speed' ), array_keys( $errors ), 'Refused for its value, not as unknown or missing.' );
		$this->assertStringContainsString( '5', $errors['scores.Speed'] );
	}

	/**
	 * A stated type may narrow the declared one, and never change it.
	 *
	 * @dataProvider provide_stated_types_outside_the_declared_one
	 *
	 * @param string               $class_name The class.
	 * @param array<string, mixed> $overrides  What is stated over it.
	 * @param string               $where      Where the message says the type was stated.
	 */
	public function test_a_stated_type_outside_the_declared_one_throws( string $class_name, array $overrides, string $where ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( $where . ' is stated as' );

		$this->validation()->get_schema( $class_name, $overrides );
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function provide_stated_types_outside_the_declared_one(): array {
		return array(
			'a named key'       => array( StatedSchemaLabels::class, array( 'properties' => array( 'labels' => array( 'properties' => array( 'a' => array( 'type' => 'integer' ) ) ) ) ), 'StatedSchemaLabels::$labels[a]' ),
			'a pattern'         => array( StatedSchemaLabels::class, array( 'properties' => array( 'labels' => array( 'patternProperties' => array( '^a' => array( 'type' => 'boolean' ) ) ) ) ), 'StatedSchemaLabels::$labels[^a]' ),
			'every other key'   => array( StatedSchemaLabels::class, array( 'properties' => array( 'labels' => array( 'additionalProperties' => array( 'type' => array( 'string', 'null' ) ) ) ) ), 'StatedSchemaLabels::$labels[*]' ),
			'a list item'       => array( StatedSchemaLists::class, array( 'properties' => array( 'ids' => array( 'items' => array( 'type' => 'string' ) ) ) ), 'StatedSchemaLists::$ids[]' ),
			'a number as an int' => array( StatedSchemaScores::class, array( 'properties' => array( 'scores' => array( 'properties' => array( 'a' => array( 'type' => 'number' ) ) ) ) ), 'StatedSchemaScores::$scores[a]' ),
		);
	}

	public function test_a_stated_type_may_narrow_the_declared_one(): void {
		$this->assertSame(
			'integer',
			$this->validation()->get_schema( StatedSchemaNumbers::class, array( 'properties' => array( 'sizes' => array( 'properties' => array( 'a' => array( 'type' => 'integer' ) ) ) ) ) )['properties']['sizes']['properties']['a']['type']
		);
		$this->assertSame(
			'object',
			$this->validation()->get_schema( StatedSchemaSkin::class, self::SKIN )['properties']['skin']['type'],
			'Anything may be stated as an object.'
		);
	}

	/**
	 * `additionalProperties: true` lets any other key in, holding what the map
	 * declares.
	 */
	public function test_any_other_key_still_holds_the_declared_value(): void {
		$overrides = array(
			'properties' => array(
				'labels' => array(
					'properties'           => array( 'a' => array( 'maxLength' => 3 ) ),
					'additionalProperties' => true,
				),
			),
		);

		$this->assertStringContainsString(
			'is not of type string',
			$this->validation()->validate( StatedSchemaLabels::class, array( 'labels' => array( 'b' => 5 ) ), $overrides )['labels.b'] ?? ''
		);
		$this->assertSame( array( 'b' => 'x' ), $this->validation()->parse( StatedSchemaLabels::class, array( 'labels' => array( 'b' => 'x' ) ), $overrides )->labels );
	}

	/**
	 * A rule on a value declared as anything runs like any other: its
	 * `sanitize()` cleans what it is given, and its `check()` refuses the
	 * cleaned value.
	 */
	public function test_a_rule_on_a_value_of_anything_runs(): void {
		$this->assertSame(
			array( 'meta.b' => 'Blocked.' ),
			$this->validation()->validate( StatedSchemaRuledAnything::class, array( 'meta' => array( 'a' => 1, 'b' => 'blocked' ) ) )
		);
		$this->assertSame(
			array(
				'a' => 1,
				'b' => 'LOUD',
				'c' => array( 'x' ),
			),
			$this->validation()->parse( StatedSchemaRuledAnything::class, array( 'meta' => array( 'a' => 1, 'b' => 'loud', 'c' => array( 'x' ) ) ) )->meta
		);
	}

	/**
	 * A check for {@see test_a_rule_on_a_value_of_anything_runs()}.
	 *
	 * @param mixed $value The value.
	 * @return string|null
	 */
	public static function refuse_blocked( mixed $value ): ?string {
		return 'BLOCKED' === $value ? 'Blocked.' : null;
	}

	/**
	 * A sanitizer for {@see test_a_rule_on_a_value_of_anything_runs()}.
	 *
	 * @param mixed $value The value.
	 * @return mixed
	 */
	public static function shout( mixed $value ): mixed {
		return \is_string( $value ) ? strtoupper( $value ) : $value;
	}
}
