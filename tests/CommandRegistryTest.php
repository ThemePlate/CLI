<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use ThemePlate\CLI\CommandRegistry;
use ThemePlate\CLI\IndexCommand;

class CommandRegistryTest extends TestCase {
	public function testAddAndDump(): void {
		CommandRegistry::add( IndexCommand::class );

		$this->assertArrayHasKey( 'index.php', CommandRegistry::dump() );
	}


	public function testDeclaresSymfonyCompatibleDefaultName(): void {
		$method = new \ReflectionMethod( IndexCommand::class, 'getDefaultName' );

		$this->assertSame( IndexCommand::class, $method->getDeclaringClass()->getName() );
	}


	public function testAddRejectsCommandWithoutName(): void {
		$this->expectException( \InvalidArgumentException::class );

		CommandRegistry::add( new Command() );
	}


	public function testAddRejectsNonCommandValues(): void {
		$this->expectException( \InvalidArgumentException::class );

		CommandRegistry::add( 123 );
	}


	public function testAddRejectsDuplicateNames(): void {
		CommandRegistry::add( IndexCommand::class );
		$this->expectException( \InvalidArgumentException::class );

		CommandRegistry::add( IndexCommand::class );
	}


	public function testAddRejectsRequiredConstructors(): void {
		// phpcs:disable Generic.CodeAnalysis.UselessOverridingMethod.Found
		$command = new #[AsCommand( name: 'required' )] class( 'required' ) extends \Symfony\Component\Console\Command\Command {
			public function __construct( string $name ) {

				parent::__construct( $name );

			}
		};
		// phpcs:enable Generic.CodeAnalysis.UselessOverridingMethod.Found
		$this->expectException( \InvalidArgumentException::class );

		CommandRegistry::add( get_class( $command ) );
	}


	public function testResetClearsCommands(): void {
		CommandRegistry::add( IndexCommand::class );
		CommandRegistry::reset();

		$this->assertSame( array(), CommandRegistry::dump() );
	}


	protected function setUp(): void {

		CommandRegistry::reset();

		parent::setUp();
	}


	protected function tearDown(): void {
		CommandRegistry::reset();

		parent::tearDown();
	}
}
