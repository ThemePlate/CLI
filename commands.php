<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\CLI;

use Symfony\Component\Console\Command\Command;
use ThemePlate\CLI\CommandRegistry;

$files = glob( __DIR__ . '/src/*Command.php' );

if ( false === $files ) {
	return;
}

foreach ( $files as $file ) {
	$class = __NAMESPACE__ . '\\' . basename( $file, '.php' );

	if ( ! class_exists( $class ) || ! is_subclass_of( $class, Command::class ) ) {
		continue;
	}

	$reflection  = new \ReflectionClass( $class );
	$constructor = $reflection->getConstructor();

	if ( ! $reflection->isInstantiable() || ( null !== $constructor && 0 < $constructor->getNumberOfRequiredParameters() ) ) {
		continue;
	}

	try {
		CommandRegistry::add( $class );
	} catch ( \InvalidArgumentException $error ) {
		continue;
	}
}
