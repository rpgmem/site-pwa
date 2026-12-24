<?php
/**
 * Every skill and agent is declared, named and reachable.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A skill (`.claude/skills/<name>/SKILL.md`) or an agent (`.claude/agents/<name>.md`)
 * is reached only through its front matter and `CLAUDE.md`: a `name` that does
 * not match its file, a missing `description`, or an agent `model` Claude Code
 * does not accept breaks it in silence, and one `CLAUDE.md` never names is
 * reached only by chance. Free Form Certificate's `ClaudeRulesReferenceTest`
 * holds the same rules there (#3021).
 *
 * It sees presence, never truth: a skill whose steps are wrong passes.
 *
 * @coversNothing
 */
final class ClaudeToolingTest extends TestCase {

	/**
	 * The repository root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * The skill and agent files, repo-relative, by glob.
	 *
	 * @return list<string>
	 */
	private static function tooling_files(): array {
		$root  = self::root();
		$files = array_merge(
			glob( $root . '/.claude/skills/*/SKILL.md' ) ?: array(),
			glob( $root . '/.claude/agents/*.md' ) ?: array()
		);
		$out   = array();
		foreach ( $files as $file ) {
			$out[] = substr( $file, strlen( $root ) + 1 );
		}
		sort( $out );
		return $out;
	}

	/**
	 * The front matter of a skill or agent file, as key => value.
	 *
	 * @param string $text The file.
	 * @return array<string, string>
	 */
	private static function front_matter( string $text ): array {
		if ( ! preg_match( '/\A---\n(.*?)\n---\n/s', $text, $front ) ) {
			return array();
		}
		preg_match_all( '/^([a-zA-Z-]+):[ \t]*(.*)$/m', $front[1], $pairs, PREG_SET_ORDER );
		$out = array();
		foreach ( $pairs as $pair ) {
			$out[ $pair[1] ] = trim( $pair[2] );
		}
		return $out;
	}

	/**
	 * The problems with one skill or agent file.
	 *
	 * @param string $tool   Its repo-relative path.
	 * @param string $text   Its contents.
	 * @param string $claude The contents of `CLAUDE.md`.
	 * @return list<string>
	 */
	private static function problems( string $tool, string $text, string $claude ): array {
		$front    = self::front_matter( $text );
		$is_skill = str_starts_with( $tool, '.claude/skills/' );
		$expected = $is_skill ? basename( dirname( $tool ) ) : basename( $tool, '.md' );
		$problems = array();
		if ( ( $front['name'] ?? '' ) !== $expected ) {
			$problems[] = sprintf( '%s: name "%s" does not match "%s"', $tool, $front['name'] ?? '', $expected );
		}
		if ( '' === ( $front['description'] ?? '' ) ) {
			$problems[] = $tool . ': no description, so a session cannot tell when it applies';
		}
		$model = $front['model'] ?? 'inherit';
		if ( ! $is_skill && ! in_array( $model, array( 'haiku', 'sonnet', 'opus', 'fable', 'inherit' ), true ) ) {
			$problems[] = sprintf( '%s: model "%s" is not one Claude Code accepts', $tool, $model );
		}
		if ( ! str_contains( $claude, '`' . $expected . '`' ) ) {
			$problems[] = sprintf( '%s: CLAUDE.md never names `%s`', $tool, $expected );
		}
		return $problems;
	}

	public function test_every_skill_and_agent_is_declared_and_named(): void {
		$claude   = (string) file_get_contents( self::root() . '/CLAUDE.md' );
		$problems = array();
		foreach ( self::tooling_files() as $tool ) {
			$problems = array_merge( $problems, self::problems( $tool, (string) file_get_contents( self::root() . '/' . $tool ), $claude ) );
		}
		self::assertSame( array(), $problems, "A skill or agent is not declared as intended:\n  " . implode( "\n  ", $problems ) );
	}

	/**
	 * Self-check: a second traversal finds the same files, and finds some.
	 */
	public function test_the_tooling_file_list_matches_a_second_traversal(): void {
		$root    = self::root();
		$recount = array();
		foreach ( scandir( $root . '/.claude/skills' ) ?: array() as $dir ) {
			if ( is_file( $root . '/.claude/skills/' . $dir . '/SKILL.md' ) ) {
				$recount[] = '.claude/skills/' . $dir . '/SKILL.md';
			}
		}
		foreach ( scandir( $root . '/.claude/agents' ) ?: array() as $name ) {
			if ( str_ends_with( $name, '.md' ) ) {
				$recount[] = '.claude/agents/' . $name;
			}
		}
		sort( $recount );

		self::assertNotSame( array(), $recount, 'No skill or agent found: the scan would pass on nothing.' );
		self::assertSame( $recount, self::tooling_files() );
	}

	/**
	 * The check reports each defect it exists for.
	 */
	public function test_each_defect_is_reported(): void {
		$claude = 'Run the `ship` skill.';
		self::assertSame( array(), self::problems( '.claude/skills/ship/SKILL.md', "---\nname: ship\ndescription: Ship it.\n---\n", $claude ) );
		self::assertCount( 1, self::problems( '.claude/skills/ship/SKILL.md', "---\nname: shipit\ndescription: Ship it.\n---\n", $claude ) );
		self::assertCount( 1, self::problems( '.claude/skills/ship/SKILL.md', "---\nname: ship\n---\n", $claude ) );
		self::assertCount( 1, self::problems( '.claude/skills/ship/SKILL.md', "---\nname: ship\ndescription: x\n---\n", 'nothing' ) );
		self::assertCount( 1, self::problems( '.claude/agents/ship.md', "---\nname: ship\ndescription: x\nmodel: gpt\n---\n", $claude ) );
	}
}
