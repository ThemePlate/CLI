<?php

/**
 * @package ThemePlate
 */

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

		$git = function ( array $arguments, string $cwd ): ?string {
			$process = new Process( array_merge( array( 'git' ), $arguments ), $cwd );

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
		$ignores = array();
		$success = true;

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
			}
		}

		$is_ignored = function ( string $directory ) use ( $ignores ): bool {
			foreach ( $ignores as $ignore ) {
				if ( 0 === strpos( $directory . DIRECTORY_SEPARATOR, $ignore ) ) {
					return true;
				}
			}

			return false;
		};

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

}
