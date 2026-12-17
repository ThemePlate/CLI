<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\CLI;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

class IndexCommand extends Command {

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
	/** @var string */
	protected static $defaultName = 'index.php';

	/** @var string */
	protected static $defaultDescription = 'Recursively add index.php';
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase


	public static function getDefaultName(): ?string {

		return self::$defaultName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	}


	protected function configure(): void {

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->setName( self::$defaultName );
		$this->setDescription( self::$defaultDescription );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->addArgument( 'path', InputArgument::OPTIONAL, 'Specify the start path', '.' );

	}


	protected function execute( InputInterface $input, OutputInterface $output ): int {

		$path = rtrim( $input->getArgument( 'path' ), '/\\' );

		if ( '' === $path ) {
			return Command::FAILURE;
		}

		$destination = realpath( $path );

		if ( false === $destination || ! is_dir( $destination ) ) {
			$output->writeln( 'Invalid path: ' . $path );

			return Command::FAILURE;
		}

		$relative = fn( string $file ): string => substr( $file, strlen( $destination ) );

		$maybe_add = function ( string $path ) use ( $relative, $output ): bool {
			$file = fn( string $base ): string => $base . DIRECTORY_SEPARATOR . 'index.php';

			if ( is_file( $file( $path ) ) ) {
				return true;
			}

			if ( file_exists( $file( $path ) ) ) {
				return false;
			}

			if ( ! copy( $file( __DIR__ ), $file( $path ) ) ) {
				$output->writeln( 'Unable to add .' . $relative( $file( $path ) ) );

				return false;
			}

			$output->writeln( 'Added .' . $relative( $file( $path ) ) );

			return true;
		};

		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$destination,
				RecursiveDirectoryIterator::SKIP_DOTS
			),
			RecursiveIteratorIterator::SELF_FIRST
		);

		$git = function ( array $arguments, string $cwd, ?string $input = null ): ?string {
			$process = new Process( array_merge( array( 'git' ), $arguments ), $cwd, null, $input );

			try {
				$exit_code = $process->run();
			} catch ( \RuntimeException $error ) {
				$exit_code = -1;
			}

			return 0 === $exit_code ? $process->getOutput() : null;
		};

		$directories = fn( string $output ): array => array_filter(
			array_map(
				fn( string $file ): string => str_replace( array( '/', '\\' ), DIRECTORY_SEPARATOR, $file ),
				explode( "\0", rtrim( $output, "\0" ) )
			),
			fn( string $file ): bool => substr( $file, -1 ) === DIRECTORY_SEPARATOR
		);

		$ignored = $git( array( 'ls-files', '-z', '--others', '--directory', '--ignored', '--exclude-standard' ), $destination );
		/** @var string[] $ignores */
		$ignores = array();
		$success = true;

		$is_ignored = function ( string $directory ) use ( &$ignores ): bool {
			foreach ( $ignores as $ignore ) {
				if ( 0 === strpos( $directory . DIRECTORY_SEPARATOR, $ignore ) ) {
					return true;
				}
			}

			return false;
		};

		if ( null !== $ignored ) {
			$ignores = array_map(
				fn( string $ignore ): string => $destination . DIRECTORY_SEPARATOR . $ignore,
				$directories( $ignored )
			);

			array_unshift( $ignores, $destination . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR );

			$work_tree = rtrim( (string) $git( array( 'rev-parse', '--show-toplevel' ), $destination ), "\r\n" );
			$toplevel  = '' === $work_tree ? false : realpath( $work_tree );

			// Untracked top-level directories are local-only (docs, tool folders) even when the excludes hiding them are not visible here.
			if ( false !== $toplevel ) {
				$untracked = $git( array( 'ls-files', '-z', '--others', '--directory', '--exclude-standard' ), $toplevel );

				foreach ( $directories( (string) $untracked ) as $directory ) {
					if ( false === strpos( substr( $directory, 0, -1 ), DIRECTORY_SEPARATOR ) ) {
						$ignores[] = $toplevel . DIRECTORY_SEPARATOR . $directory;
					}
				}

				$ignores = array_merge( $ignores, $this->export_ignored( $toplevel, $destination, $files, $is_ignored, $git ) );
			}
		}

		foreach ( $files as $fileinfo ) {
			if ( ! $fileinfo->isDir() ) {
				continue;
			}

			$directory = $fileinfo->getRealPath();

			if ( false === $directory ) {
				continue;
			}

			if ( array() !== $ignores ) {
				if ( ! $is_ignored( $directory ) ) {
					$success = $maybe_add( $directory ) && $success;
				}

				continue;
			}

			if ( false !== strpos( $relative( $directory ), DIRECTORY_SEPARATOR . '.' ) ) {
				continue;
			}

			if ( false !== strpos( $relative( $directory ), DIRECTORY_SEPARATOR . 'node_modules' ) ) {
				continue;
			}

			if ( false !== strpos( $relative( $directory ), DIRECTORY_SEPARATOR . 'vendor' ) ) {
				continue;
			}

			$success = $maybe_add( $directory ) && $success;
		}

		if ( ! $is_ignored( $destination ) ) {
			$success = $maybe_add( $destination ) && $success;
		}

		return $success ? Command::SUCCESS : Command::FAILURE;

	}


	/**
	 * Folders git marks export-ignore never ship, but the attribute is set only on the path its pattern matches,
	 * so each one is returned as a prefix that covers its whole subtree.
	 *
	 * @param iterable<\SplFileInfo>                         $files      Entries under the start path.
	 * @param callable(string): bool                         $is_ignored Whether a folder is already skipped.
	 * @param callable(string[], string, ?string): ?string   $git        Runs git, returning its output or null on failure.
	 *
	 * @return string[]
	 */
	private function export_ignored( string $toplevel, string $destination, iterable $files, callable $is_ignored, callable $git ): array {

		$prefix     = $toplevel . DIRECTORY_SEPARATOR;
		$candidates = array();

		$directory = $destination;

		while ( 0 === strpos( $directory, $prefix ) ) {
			$candidates[] = $directory;
			$directory    = dirname( $directory );
		}

		foreach ( $files as $fileinfo ) {
			$directory = $fileinfo->isDir() ? $fileinfo->getRealPath() : false;

			if ( false !== $directory && 0 === strpos( $directory, $prefix ) && ! $is_ignored( $directory ) ) {
				$candidates[] = $directory;
			}
		}

		if ( array() === $candidates ) {
			return array();
		}

		$paths = array_map(
			fn( string $directory ): string => str_replace( DIRECTORY_SEPARATOR, '/', substr( $directory, strlen( $prefix ) ) ),
			$candidates
		);

		$attributes = $git( array( 'check-attr', '-z', '--stdin', 'export-ignore' ), $toplevel, implode( "\0", $paths ) . "\0" );
		$exports    = array();

		foreach ( array_chunk( explode( "\0", (string) $attributes ), 3 ) as $fields ) {
			if ( 3 === count( $fields ) && 'set' === $fields[2] ) {
				$exports[] = $prefix . str_replace( '/', DIRECTORY_SEPARATOR, $fields[0] ) . DIRECTORY_SEPARATOR;
			}
		}

		return $exports;

	}

}
