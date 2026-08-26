<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

class BinSuiteTest extends TestCase {

	public function testProjectAutoloaderExists(): void {
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/vendor/autoload.php' );
	}
}
