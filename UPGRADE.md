# Upgrade guide

## From 1.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later.
- `symfony/console` `^7.0` and `symfony/process` `^7.0`.
- For maintainers only (require-dev): `themeplate/tester` `^3`.

### Breaking changes

#### A command's `static $defaultName` is no longer read

- Affects: callers that register a command class by name with `CommandRegistry::add()`
  and set its name only through `protected static $defaultName`.
- If not migrated: `CommandRegistry::add()` throws `InvalidArgumentException` with
  "Command name must be set.", because Symfony 7 does not read `$defaultName`.
- Migrate: either name the command with `#[AsCommand]` and keep registering it by class
  name:

  ```php
  // 1.x
  class MyCommand extends Command {
  	protected static $defaultName = 'my-command';
  }

  CommandRegistry::add( MyCommand::class );

  // 3.0
  use Symfony\Component\Console\Attribute\AsCommand;

  #[AsCommand( name: 'my-command' )]
  class MyCommand extends Command {
  }

  CommandRegistry::add( MyCommand::class );
  ```

  or set the name in the constructor and register an instance:

  ```php
  // 3.0
  class MyCommand extends Command {
  	public function __construct() {
  		parent::__construct( 'my-command' );
  	}
  }

  CommandRegistry::add( new MyCommand() );
  ```

  A name set only in the constructor is not seen when the class is registered by name.
