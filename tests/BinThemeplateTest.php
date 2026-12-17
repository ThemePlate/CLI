<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class BinThemeplateTest extends TestCase {
	public function testRunsOutsideProjectDirectory(): void {
		$process = new Process(
			array( PHP_BINARY, dirname( __DIR__ ) . '/bin/themeplate', '--version' ),
			sys_get_temp_dir()
		);

		$process->run();

		$this->assertTrue( $process->isSuccessful(), $process->getErrorOutput() );
	}


	public function testRunsFromComposerBinProxy(): void {
		$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'themeplate-cli-bin-' . uniqid();
		$bin  = $path . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin';

		mkdir( $bin, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		copy( dirname( __DIR__ ) . '/bin/themeplate', $bin . DIRECTORY_SEPARATOR . 'themeplate' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy_copy
		file_put_contents( $path . DIRECTORY_SEPARATOR . 'run.php', "<?php\n\$_composer_autoload_path = '" . addslashes( dirname( __DIR__ ) . '/vendor/autoload.php' ) . "';\nrequire __DIR__ . '/vendor/bin/themeplate';\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		try {
			$process = new Process( array( PHP_BINARY, $path . DIRECTORY_SEPARATOR . 'run.php', '--version' ) );

			$process->run();

			$this->assertTrue( $process->isSuccessful(), $process->getErrorOutput() );
		} finally {
			unlink( $path . DIRECTORY_SEPARATOR . 'run.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $bin . DIRECTORY_SEPARATOR . 'themeplate' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			rmdir( $bin ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			rmdir( dirname( $bin ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
