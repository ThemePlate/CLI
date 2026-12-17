<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ThemePlate\CLI\CommandFactory;
use ThemePlate\CLI\IndexCommand;

class CommandFactorySuiteTest extends TestCase {

	public function testCreatesIndexCommand(): void {
		$factory = new CommandFactory( IndexCommand::class );

		$this->assertInstanceOf( IndexCommand::class, $factory() );
	}
}
