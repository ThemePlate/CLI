<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\CLI;

use Symfony\Component\Console\Command\Command;

class CommandRegistry {

	/** @var array<string, CommandFactory> */
	protected static array $commands = array();


	/** @param mixed $command */
	public static function add( $command ): void {

		if ( $command instanceof Command ) {
			$name = $command->getName();
		} elseif ( is_string( $command ) && is_subclass_of( $command, Command::class ) ) {
			$reflection  = new \ReflectionClass( $command );
			$constructor = $reflection->getConstructor();

			if ( null !== $constructor && 0 < $constructor->getNumberOfRequiredParameters() ) {
				throw new \InvalidArgumentException( 'Command constructor must not require arguments.' );
			}

			$name = $command::getDefaultName();
		} else {
			throw new \InvalidArgumentException( 'Command class must extend Symfony Command.' );
		}

		if ( null === $name ) {
			throw new \InvalidArgumentException( 'Command name must be set.' );
		}

		if ( isset( self::$commands[ $name ] ) ) {
			throw new \InvalidArgumentException( 'Command name must be unique.' );
		}

		self::$commands[ $name ] = new CommandFactory( $command );

	}


	public static function reset(): void {

		self::$commands = array();

	}


	/** @return array<string, CommandFactory> */
	public static function dump(): array {

		return self::$commands;

	}

}
