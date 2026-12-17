<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace Tests;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\CLI\IndexCommand;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Process\Process;

class IndexCommandTest extends TestCase {
	private const GIT_ENV = array( 'GIT_CONFIG_COUNT', 'GIT_CONFIG_GLOBAL', 'GIT_CONFIG_NOSYSTEM', 'HOME', 'XDG_CONFIG_HOME' );

	/** @var array<string, mixed> */
	private array $env_backup = array();

	private string $git_home = '';


	protected function setUp(): void {
		// Hide machine-level git config and excludes, as on CI or in a container with another HOME.
		$this->git_home = $this->makePath( '-home' );

		foreach ( self::GIT_ENV as $name ) {
			if ( array_key_exists( $name, $_ENV ) ) {
				$this->env_backup[ $name ] = $_ENV[ $name ];
			}
		}

		$_ENV['GIT_CONFIG_COUNT']    = '0';
		$_ENV['GIT_CONFIG_GLOBAL']   = $this->git_home . DIRECTORY_SEPARATOR . 'gitconfig';
		$_ENV['GIT_CONFIG_NOSYSTEM'] = '1';
		$_ENV['HOME']                = $this->git_home;
		$_ENV['XDG_CONFIG_HOME']     = $this->git_home;
	}


	protected function tearDown(): void {
		foreach ( self::GIT_ENV as $name ) {
			unset( $_ENV[ $name ] );
		}

		$_ENV += $this->env_backup;

		$this->removePath( $this->git_home );
	}


	public function testExecuteSkipsUntrackedTopLevelDirectory(): void {
		$path = $this->makeGitPath( array( 'docs/adr', 'docs/research/notes' ) );

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . 'docs' ) );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteSkipsUntrackedTopLevelDotDirectory(): void {
		$path = $this->makeGitPath( array( '.claude/skills' ) );

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . '.claude' ) );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteSkipsStartPathInsideUntrackedTopLevelDirectory(): void {
		$path = $this->makeGitPath( array( 'docs/adr' ) );

		try {
			$this->executeCommand( $path . DIRECTORY_SEPARATOR . 'docs' )->assertCommandIsSuccessful();

			$this->assertSame( array(), $this->findIndexFiles( $path ) );
		} finally {
			$this->removePath( $path );
		}
	}


	/**
	 * @dataProvider provideStartPathsAboveNestedUntracked
	 */
	public function testExecuteGuardsUntrackedDirectoryInsideTrackedDirectory( string $start ): void {
		$path = $this->makeGitPath( array( 'dependencies/NewLib/src' ), array( 'dependencies/autoload.php' ) );
		$lib  = $path . DIRECTORY_SEPARATOR . 'dependencies' . DIRECTORY_SEPARATOR . 'NewLib';

		try {
			$this->executeCommand( $path . $start )->assertCommandIsSuccessful();

			$this->assertFileExists( $lib . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $lib . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	/**
	 * @return array<string, string[]>
	 */
	public function provideStartPathsAboveNestedUntracked(): array {
		return array(
			'work-tree root'    => array( '' ),
			'tracked directory' => array( DIRECTORY_SEPARATOR . 'dependencies' ),
		);
	}


	/**
	 * @dataProvider provideStartPathsForExportIgnored
	 */
	public function testExecuteSkipsExportIgnoredDirectory( string $start ): void {
		$path = $this->makeGitPath( array(), array( '.github/workflows/checks.yml', 'src/Plugin.php' ), "/.github export-ignore\n" );

		try {
			$this->executeCommand( $path . $start )->assertCommandIsSuccessful();

			$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . '.github' ) );
		} finally {
			$this->removePath( $path );
		}
	}


	/**
	 * @return array<string, string[]>
	 */
	public function provideStartPathsForExportIgnored(): array {
		return array(
			'work-tree root'        => array( '' ),
			'export-ignored folder' => array( DIRECTORY_SEPARATOR . '.github' ),
			'inside export-ignored' => array( DIRECTORY_SEPARATOR . '.github' . DIRECTORY_SEPARATOR . 'workflows' ),
		);
	}


	public function testExecuteSkipsExportIgnoredDirectoryWithoutPathArgument(): void {
		$path = $this->makeGitPath( array(), array( '.github/workflows/checks.yml', 'src/Plugin.php' ), "/.github export-ignore\n" );
		$cwd  = getcwd();

		$this->assertNotFalse( $cwd );
		chdir( $path );

		try {
			$tester = new CommandTester( new IndexCommand() );

			$tester->execute( array() );
			$tester->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . '.github' ) );
		} finally {
			chdir( $cwd );
			$this->removePath( $path );
		}
	}


	public function testExecuteSkipsExportIgnoredNonDotDirectoryAndItsSubtree(): void {
		$path = $this->makeGitPath( array(), array( 'tools/sub/run.sh', 'src/Plugin.php' ), "tools export-ignore\n" );

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . 'tools' ) );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteHonorsNestedExportIgnoreAndKeepsExistingGuard(): void {
		$path  = $this->makeGitPath( array(), array( 'lib/.gitattributes', 'lib/build/assets/out.txt', 'lib/build/index.php' ) );
		$lib   = $path . DIRECTORY_SEPARATOR . 'lib';
		$guard = $lib . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'index.php';

		file_put_contents( $lib . DIRECTORY_SEPARATOR . '.gitattributes', "build export-ignore\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $guard, '<?php // custom' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		try {
			$this->executeCommand( $lib )->assertCommandIsSuccessful();

			$this->assertFileExists( $lib . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertSame( array( $guard ), $this->findIndexFiles( $lib . DIRECTORY_SEPARATOR . 'build' ) );
			$this->assertStringEqualsFile( $guard, '<?php // custom' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteGuardsTrackedDirectoriesWithoutExportIgnore(): void {
		$path = $this->makeGitPath( array(), array( '.github/workflows/checks.yml', 'assets/dist/.vite/manifest.json', 'tools/run.sh' ), "tools export-ignore\n" );

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . '.github' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . '.github' . DIRECTORY_SEPARATOR . 'workflows' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . '.vite' . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteGuardsShippedDirectoriesBesideExportIgnored(): void {
		$path = $this->makeGitPath( array(), array( '.github/workflows/checks.yml', 'src/Plugin.php' ), "/.github export-ignore\n" );

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteGuardsTrackedDirectoriesAndKeepsExistingGuards(): void {
		$path  = $this->makeGitPath( array(), array( 'src/Plugin.php', 'assets/index.php' ) );
		$guard = $path . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'index.php';

		file_put_contents( $guard, '<?php // custom' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertStringEqualsFile( $guard, '<?php // custom' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteSkipsToolDirectoriesOutsideGit(): void {
		$path = $this->makePath();

		foreach ( array( '.cache/one', 'node_modules/pkg', 'vendor/pkg', 'src' ) as $directory ) {
			mkdir( $path . DIRECTORY_SEPARATOR . $directory, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}

		try {
			$this->executeCommand( $path )->assertCommandIsSuccessful();

			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'index.php' );

			foreach ( array( '.cache', 'node_modules', 'vendor' ) as $directory ) {
				$this->assertSame( array(), $this->findIndexFiles( $path . DIRECTORY_SEPARATOR . $directory ) );
			}
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecute(): void {
		$path = $this->makePath();

		mkdir( $path . DIRECTORY_SEPARATOR . 'one' . DIRECTORY_SEPARATOR . 'two', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir

		try {
			$tester = $this->executeCommand( $path );

			$tester->assertCommandIsSuccessful();
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'one' . DIRECTORY_SEPARATOR . 'index.php' );
			$this->assertFileExists( $path . DIRECTORY_SEPARATOR . 'one' . DIRECTORY_SEPARATOR . 'two' . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteFailsForMissingPath(): void {
		$path = $this->makePath();

		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

		$tester = $this->executeCommand( $path );

		$this->assertSame( Command::FAILURE, $tester->getStatusCode() );
		$this->assertStringContainsString( 'Invalid path', $tester->getDisplay() );
	}


	public function testExecuteRejectsRootPath(): void {
		$path = $this->makePath();
		$cwd  = getcwd();

		$this->assertNotFalse( $cwd );
		chdir( $path );

		try {
			$tester = $this->executeCommand( DIRECTORY_SEPARATOR );

			$this->assertSame( Command::FAILURE, $tester->getStatusCode() );
			$this->assertFileDoesNotExist( $path . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			chdir( $cwd );
			$this->removePath( $path );
		}
	}


	public function testExecuteDoesNotRunShellCodeFromPath(): void {
		$marker = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'themeplate-cli-marker-' . uniqid();
		$path   = $this->makePath( ';touch ' . $marker . ';' );

		try {
			$this->executeCommand( $path );

			$this->assertFileDoesNotExist( $marker );
		} finally {
			if ( file_exists( $marker ) ) {
				unlink( $marker ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}

			$this->removePath( $path );
		}
	}


	public function testExecuteHonorsGitIgnoreForPathWithSpaces(): void {
		$path = $this->makePath( ' with spaces' );

		mkdir( $path . DIRECTORY_SEPARATOR . 'ignored', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		file_put_contents( $path . DIRECTORY_SEPARATOR . '.gitignore', "ignored/\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		( new Process( array( 'git', 'init' ), $path ) )->mustRun();

		try {
			$tester = $this->executeCommand( $path );

			$tester->assertCommandIsSuccessful();
			$this->assertFileDoesNotExist( $path . DIRECTORY_SEPARATOR . 'ignored' . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteRejectsIndexPhpDirectory(): void {
		$path = $this->makePath();

		mkdir( $path . DIRECTORY_SEPARATOR . 'index.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir

		try {
			$tester = $this->executeCommand( $path );

			$this->assertSame( Command::FAILURE, $tester->getStatusCode() );
			$this->assertDirectoryExists( $path . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	public function testExecuteHonorsGitIgnoreForNonAsciiPath(): void {
		$path    = $this->makePath();
		$ignored = 'ignored-' . "\xc3\xa9";

		mkdir( $path . DIRECTORY_SEPARATOR . $ignored, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		file_put_contents( $path . DIRECTORY_SEPARATOR . '.gitignore', $ignored . "/\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		( new Process( array( 'git', 'init' ), $path ) )->mustRun();

		try {
			$tester = $this->executeCommand( $path );

			$tester->assertCommandIsSuccessful();
			$this->assertFileDoesNotExist( $path . DIRECTORY_SEPARATOR . $ignored . DIRECTORY_SEPARATOR . 'index.php' );
		} finally {
			$this->removePath( $path );
		}
	}


	private function executeCommand( string $path ): CommandTester {
		$command = new IndexCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		$tester->execute( compact( 'path' ) );

		return $tester;
	}


	private function makePath( string $suffix = '' ): string {
		$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'themeplate-cli-' . uniqid() . $suffix;

		mkdir( $path, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir

		return $path;
	}


	/**
	 * @param string[] $untracked Directories to create, relative to the repo.
	 * @param string[] $tracked    Files to create and stage, relative to the repo.
	 * @param string   $attributes Contents of the repo's .gitattributes, if any.
	 */
	private function makeGitPath( array $untracked, array $tracked = array(), string $attributes = '' ): string {
		$path = $this->makePath();

		( new Process( array( 'git', 'init' ), $path ) )->mustRun();

		if ( '' !== $attributes ) {
			file_put_contents( $path . DIRECTORY_SEPARATOR . '.gitattributes', $attributes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		foreach ( $untracked as $directory ) {
			mkdir( $path . DIRECTORY_SEPARATOR . $directory, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}

		foreach ( $tracked as $file ) {
			$file = $path . DIRECTORY_SEPARATOR . $file;

			if ( ! is_dir( dirname( $file ) ) ) {
				mkdir( dirname( $file ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			}

			file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		if ( array() !== $tracked ) {
			( new Process( array_merge( array( 'git', 'add', '--' ), $tracked ), $path ) )->mustRun();
		}

		return $path;
	}


	/**
	 * @return string[]
	 */
	private function findIndexFiles( string $path ): array {
		$found = array();
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$path,
				RecursiveDirectoryIterator::SKIP_DOTS
			)
		);

		foreach ( $files as $fileinfo ) {
			if ( 'index.php' === $fileinfo->getFilename() ) {
				$found[] = $fileinfo->getPathname();
			}
		}

		return $found;
	}


	private function removePath( string $path ): void {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$path,
				RecursiveDirectoryIterator::SKIP_DOTS
			),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $fileinfo ) {
			if ( $fileinfo->isDir() ) {
				rmdir( $fileinfo->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

				continue;
			}

			unlink( $fileinfo->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
