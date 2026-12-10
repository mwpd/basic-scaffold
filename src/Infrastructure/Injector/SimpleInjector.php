<?php
/**
 * MWPD Basic Plugin Scaffold.
 *
 * @package   MWPD\BasicScaffold
 * @author    Alain Schlesser <alain.schlesser@gmail.com>
 * @license   MIT
 * @link      https://www.mwpd.io/
 * @copyright 2019 Alain Schlesser
 */

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Infrastructure\Injector;

use Closure;
use MWPD\BasicScaffold\Exception\FailedToMakeInstance;
use MWPD\BasicScaffold\Infrastructure\Injector;
use MWPD\BasicScaffold\Infrastructure\Instantiator;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

/**
 * A simplified implementation of a dependency injector.
 *
 * @phpstan-type ParameterDescriptor array{
 *     name: string,
 *     dependency: class-string|null,
 *     allows_null: bool,
 *     parameter: ReflectionParameter
 * }
 * @psalm-type ParameterDescriptor array{
 *     name: string,
 *     dependency: class-string|null,
 *     allows_null: bool,
 *     parameter: ReflectionParameter
 * }
 */
final class SimpleInjector implements Injector {

	/**
	 * Special-case index key for handling globally defined named arguments.
	 *
	 * This is typed as a class-string to ensure that it fits the type requirements.
	 *
	 * @var string
	 */
	public const GLOBAL_ARGUMENTS = '__global__';

	/**
	 * Mapping of interfaces to classes.
	 *
	 * @var array<class-string,class-string>
	 */
	private array $mappings = [];

	/**
	 * Mapping of shared instances.
	 *
	 * @var array<object|null>
	 */
	private array $shared_instances = [];

	/**
	 * Mapping of delegates.
	 *
	 * @var array<callable>
	 */
	private array $delegates = [];

	/**
	 * Cached arities of registered delegates, keyed by class name.
	 *
	 * @var array<class-string, int>
	 */
	private array $delegate_arities = [];

	/**
	 * Mapping of argument names to values.
	 *
	 * @var array<array<string, mixed>>
	 */
	private array $argument_mappings = [
		self::GLOBAL_ARGUMENTS => [],
	];

	/**
	 * Cached validated class reflections keyed by declared class name.
	 *
	 * @var array<class-string, ReflectionClass<object>>
	 */
	private array $class_reflections = [];

	/**
	 * Cached instantiability flags keyed by declared class name.
	 *
	 * @var array<class-string, bool>
	 */
	private array $instantiable_classes = [];

	/**
	 * Cached constructor parameter descriptors keyed by declared class name.
	 *
	 * @var array<class-string, array<int, ParameterDescriptor>>
	 */
	private array $constructor_parameters = [];

	/**
	 * Instantiator to use.
	 */
	private Instantiator $instantiator;

	/**
	 * Instantiate a SimpleInjector object.
	 *
	 * @param Instantiator|null $instantiator Optional. Instantiator to use.
	 */
	public function __construct( ?Instantiator $instantiator = null ) {
		$this->instantiator = $instantiator ?? $this->get_fallback_instantiator();
	}

	/**
	 * Make an object instance out of an interface or class.
	 *
	 * @param class-string         $interface_or_class Interface or class to make an object
	 *                                                 instance out of.
	 * @param array<string, mixed> $arguments          Optional. Additional arguments
	 *                                                 to pass to the constructor.
	 *                                                 Defaults to an empty array.
	 * @return object Instantiated object.
	 * @throws FailedToMakeInstance If the object could not be instantiated.
	 */
	public function make( string $interface_or_class, array $arguments = [] ): object {
		return $this->make_dependency(
			new InjectionChain(),
			$interface_or_class,
			$arguments
		);
	}

	/**
	 * Bind a given interface or class to an implementation.
	 *
	 * Note: The implementation can be an interface as well, as long as it can
	 * be resolved to an instantiatable class at runtime.
	 *
	 * @param class-string $from Interface or class to bind an implementation to.
	 * @param class-string $to   Interface or class that provides the implementation.
	 *
	 * @return self
	 */
	public function bind( string $from, string $to ): Injector {
		$this->mappings[ $from ] = $to;

		return $this;
	}

	/**
	 * Bind an argument for a class to a specific value.
	 *
	 * @param class-string $interface_or_class Interface or class to bind an argument
	 *                                   for.
	 * @param string       $argument_name      Argument name to bind a value to.
	 * @param mixed        $value              Value to bind the argument to.
	 *
	 * @return self
	 */
	public function bind_argument(
		string $interface_or_class,
		string $argument_name,
		$value
	): Injector {
		$this->argument_mappings[ $interface_or_class ][ $argument_name ] = $value;

		return $this;
	}

	/**
	 * Always reuse and share the same instance for the provided interface or
	 * class.
	 *
	 * @param class-string $interface_or_class Interface or class to reuse.
	 *
	 * @return self
	 */
	public function share( string $interface_or_class ): Injector {
		$this->shared_instances[ $interface_or_class ] = null;

		return $this;
	}

	/**
	 * Delegate instantiation of an interface or class to a callable.
	 *
	 * @param class-string $interface_or_class Interface or class to delegate the
	 *                                   instantiation of.
	 * @param callable     $delegation         Callable to use for instantiation.
	 *
	 * @return self
	 */
	public function delegate( string $interface_or_class, callable $delegation ): Injector {
		$this->delegates[ $interface_or_class ] = $delegation;
		unset( $this->delegate_arities[ $interface_or_class ] );

		return $this;
	}

	/**
	 * Make an object instance out of an interface or class.
	 *
	 * Both make() and the dependencies it resolves go through this one path,
	 * so sharing and delegation behave the same at the top of the object
	 * graph and anywhere inside it.
	 *
	 * @param InjectionChain       $injection_chain    Injection chain to track
	 *                                                 resolutions.
	 * @param class-string         $interface_or_class Interface or class to make an
	 *                                                 object instance out of.
	 * @param array<string, mixed> $arguments          Optional. Additional arguments
	 *                                                 to pass to the constructor.
	 *                                                 Defaults to an empty array.
	 * @return object Instantiated object.
	 * @throws FailedToMakeInstance If the object could not be instantiated.
	 */
	private function make_dependency(
		InjectionChain $injection_chain,
		string $interface_or_class,
		array $arguments = []
	): object {
		[ $injection_chain, $resolution_path ] = $this->resolve(
			$injection_chain,
			$interface_or_class
		);

		$class_name      = $injection_chain->get_class();
		$shared_instance = $this->find_shared_instance( $resolution_path );

		if ( null !== $shared_instance ) {
			$this->store_shared_instance( $resolution_path, $shared_instance );

			return $shared_instance;
		}

		if ( $this->has_delegate( $class_name ) ) {
			$object = $this->make_with_delegate( $class_name, $arguments );
		} else {
			$reflection = $this->get_class_reflection( $class_name );
			$this->ensure_is_instantiable( $reflection );

			$dependencies = $this->get_dependencies_for(
				$injection_chain,
				$reflection,
				$arguments
			);

			$object = $this->instantiator->instantiate( $class_name, $dependencies );
		}

		$this->store_shared_instance( $resolution_path, $object );

		return $object;
	}

	/**
	 * Find an instance already shared under any name on a resolution path.
	 *
	 * Sharing is configured by name, and the name that was shared can be any
	 * step between what was asked for and the class that gets built: an
	 * interface, an alias bound to another one, or the class itself.
	 *
	 * @param array<int, class-string> $resolution_path Names the request
	 *                                                  resolves through.
	 * @return object|null Shared instance, or null if none was made yet.
	 */
	private function find_shared_instance( array $resolution_path ): ?object {
		foreach ( $resolution_path as $name ) {
			if ( isset( $this->shared_instances[ $name ] ) ) {
				return $this->shared_instances[ $name ];
			}
		}

		return null;
	}

	/**
	 * Store an instance under every shared name on a resolution path.
	 *
	 * Names that were not shared are left alone, so sharing an interface does
	 * not also share its implementation when that is asked for directly.
	 *
	 * @param array<int, class-string> $resolution_path Names the request
	 *                                                  resolves through.
	 * @param object                   $instance        Instance to share.
	 */
	private function store_shared_instance( array $resolution_path, object $instance ): void {
		foreach ( $resolution_path as $name ) {
			if ( \array_key_exists( $name, $this->shared_instances ) ) {
				$this->shared_instances[ $name ] = $instance;
			}
		}
	}

	/**
	 * Resolve an interface or class through configured bindings in a single walk.
	 *
	 * @param InjectionChain $injection_chain    Injection chain to track
	 *                                           resolutions.
	 * @param class-string   $interface_or_class Interface or class to resolve.
	 * @return array{0: InjectionChain, 1: array<int, class-string>} Updated injection chain
	 *                                                               and every name resolved
	 *                                                               from requested to final.
	 * @throws FailedToMakeInstance If a circular reference is detected.
	 */
	private function resolve(
		InjectionChain $injection_chain,
		string $interface_or_class
	): array {
		$path = [];

		while ( true ) {
			// The chain only holds the ancestry of the current branch, so meeting
			// a resolution again here means a real cycle, whether through
			// constructors or through bindings.
			if ( $injection_chain->has_resolution( $interface_or_class ) ) {
				throw FailedToMakeInstance::for_circular_reference(
					$interface_or_class,
					$injection_chain->get_resolutions()
				);
			}

			$injection_chain = $injection_chain->add_resolution( $interface_or_class );
			$path[]          = $interface_or_class;

			if ( ! \array_key_exists( $interface_or_class, $this->mappings ) ) {
				break;
			}

			$interface_or_class = $this->mappings[ $interface_or_class ];
		}

		return [ $injection_chain->add_to_chain( $interface_or_class ), $path ];
	}

	/**
	 * Get the array of constructor dependencies for a given reflected class.
	 *
	 * @param InjectionChain       $injection_chain Injection chain to track
	 *                                              resolutions.
	 * @param ReflectionClass      $reflection      Reflected class to get the
	 *                                              dependencies for.
	 * @param array<string, mixed> $arguments       Associative array of directly
	 *                                              provided arguments.
	 * @phpstan-param ReflectionClass<object> $reflection
	 * @return array<string, mixed> Array of dependencies that represent the arguments for the class' constructor.
	 */
	private function get_dependencies_for(
		InjectionChain $injection_chain,
		ReflectionClass $reflection,
		array $arguments = []
	): array {
		$parameters = $this->get_constructor_parameters( $reflection );

		if ( [] === $parameters ) {
			return [];
		}

		$class = $reflection->getName();

		/**
		 * The keys will be preserved in the returned array.
		 *
		 * @var array<string, mixed>
		 */
		return \array_map(
			/**
			 * Mixed return can only be provided directly from PHP 8.0 onwards.
			 *
			 * @param ParameterDescriptor $descriptor Cached parameter metadata.
			 * @return mixed
			 */
			fn( array $descriptor ) => $this->resolve_argument(
				$injection_chain,
				$class,
				$descriptor,
				$arguments
			),
			$parameters
		);
	}

	/**
	 * Get cached constructor parameter descriptors for a reflected class.
	 *
	 * @param ReflectionClass $reflection Reflected class to inspect.
	 * @phpstan-param ReflectionClass<object> $reflection
	 * @return array<int, ParameterDescriptor> Cached descriptors.
	 */
	private function get_constructor_parameters( ReflectionClass $reflection ): array {
		$class_name = $reflection->getName();

		if ( \array_key_exists( $class_name, $this->constructor_parameters ) ) {
			return $this->constructor_parameters[ $class_name ];
		}

		$constructor = $reflection->getConstructor();

		if ( null === $constructor ) {
			$this->constructor_parameters[ $class_name ] = [];

			return [];
		}

		$descriptors = [];

		foreach ( $constructor->getParameters() as $parameter ) {
			$type       = $parameter->getType();
			$dependency = null;

			/*
			 * Only a single class or interface name can be autowired. Anything
			 * else is resolved by the parameter's name, through the arguments
			 * passed to make(), the bound arguments and the default value: no
			 * type, a builtin type, and a union or intersection type (PHP 8.0 and
			 * 8.1), which names several types and so no single one to build.
			 * Checking for ReflectionNamedType, the only type reflection PHP 7.4
			 * returns, keeps the newer reflection classes out of the code.
			 */
			if ( $type instanceof ReflectionNamedType && ! $type->isBuiltin() ) {
				/**
				 * A non-builtin named type is a class or interface name.
				 *
				 * @var class-string $dependency
				 */
				$dependency = $type->getName();
			}

			$descriptors[] = [
				'name'        => $parameter->getName(),
				'dependency'  => $dependency,
				'allows_null' => $parameter->allowsNull(),
				'parameter'   => $parameter,
			];
		}

		$this->constructor_parameters[ $class_name ] = $descriptors;

		return $descriptors;
	}

	/**
	 * Check whether an interface or class has explicit injector configuration.
	 *
	 * @param class-string $interface_or_class Interface or class name to check.
	 * @return bool Whether a binding, delegate, or shared entry exists.
	 */
	private function is_configured( string $interface_or_class ): bool {
		return \array_key_exists( $interface_or_class, $this->mappings )
			|| \array_key_exists( $interface_or_class, $this->delegates )
			|| \array_key_exists( $interface_or_class, $this->shared_instances );
	}

	/**
	 * Check whether a reflected class is instantiable, caching the result.
	 *
	 * @param ReflectionClass $reflection Reflected class to check.
	 * @phpstan-param ReflectionClass<object> $reflection
	 * @return bool Whether the reflected class can be instantiated directly.
	 */
	private function is_instantiable( ReflectionClass $reflection ): bool {
		$class_name = $reflection->getName();

		if ( ! \array_key_exists( $class_name, $this->instantiable_classes ) ) {
			$this->instantiable_classes[ $class_name ] = $reflection->isInstantiable();
		}

		return $this->instantiable_classes[ $class_name ];
	}

	/**
	 * Ensure that a given reflected class is instantiable.
	 *
	 * @param ReflectionClass $reflection Reflected class to check.
	 * @phpstan-param ReflectionClass<object> $reflection
	 * @throws FailedToMakeInstance If the interface could not be resolved.
	 */
	private function ensure_is_instantiable( ReflectionClass $reflection ): void {
		if ( ! $this->is_instantiable( $reflection ) ) {
			throw FailedToMakeInstance::for_unresolved_interface( $reflection->getName() );
		}
	}

	/**
	 * Resolve a given reflected argument.
	 *
	 * Precedence for single class/interface typed parameters:
	 *  1. Direct arguments passed to make().
	 *  2. Class-specific arguments configured via bind_argument().
	 *  3. Global arguments configured via bind_argument( GLOBAL_ARGUMENTS, ... )
	 *     when compatible with the parameter's declared type.
	 *  4. Configured bindings, delegations, or shared entries (propagating any
	 *     failure without substituting a default).
	 *  5. Autowiring for instantiable concrete classes.
	 *  6. The parameter's declared default value when an unconfigured type is
	 *     not instantiable (interface or abstract class), honoring poka-yoke
	 *     defaults (design principle 3).
	 *
	 * @param InjectionChain       $injection_chain Injection chain to track
	 *                                              resolutions.
	 * @param class-string         $class_name      Name of the class to
	 *                                              resolve the arguments for.
	 * @param array                $descriptor      Cached parameter metadata.
	 * @param array<string, mixed> $arguments       Associative array of
	 *                                              directly provided
	 *                                              arguments.
	 * @phpstan-param ParameterDescriptor $descriptor
	 * @psalm-param ParameterDescriptor $descriptor
	 * @return mixed Resolved value of the argument.
	 */
	private function resolve_argument(
		InjectionChain $injection_chain,
		string $class_name,
		array $descriptor,
		array $arguments
	) {
		$dependency = $descriptor['dependency'];
		$parameter  = $descriptor['parameter'];

		if ( null === $dependency ) {
			return $this->resolve_argument_by_name(
				$class_name,
				$parameter,
				$arguments
			);
		}

		$name = $descriptor['name'];

		// 1. Direct arguments passed to make().
		if ( \array_key_exists( $name, $arguments ) ) {
			return $arguments[ $name ];
		}

		// 2. Class-specific bound arguments.
		if ( \array_key_exists( $class_name, $this->argument_mappings )
			&& \array_key_exists( $name, $this->argument_mappings[ $class_name ] ) ) {
			return $this->argument_mappings[ $class_name ][ $name ];
		}

		// 3. Type-compatible global bound arguments.
		if ( \array_key_exists( $name, $this->argument_mappings[ self::GLOBAL_ARGUMENTS ] ) ) {
			$global_value = $this->argument_mappings[ self::GLOBAL_ARGUMENTS ][ $name ];

			if (
				( \is_object( $global_value ) && $global_value instanceof $dependency )
				|| ( null === $global_value && $descriptor['allows_null'] )
			) {
				return $global_value;
			}
		}

		// 4-6. Explicit configuration always resolves via make_dependency() so
		// broken configuration fails loudly. Only an unconfigured, non-instantiable
		// type (an interface or abstract class) may use its declared default.
		if ( ! $this->is_configured( $dependency ) ) {
			$reflection = $this->get_class_reflection( $dependency );

			if ( ! $this->is_instantiable( $reflection ) ) {
				return $this->resolve_default_or_fail_interface(
					$class_name,
					$dependency,
					$parameter
				);
			}
		}

		return $this->make_dependency( $injection_chain, $dependency );
	}

	/**
	 * Return the declared default for an unconfigured non-instantiable parameter,
	 * or throw the unresolved-interface exception when the parameter is required.
	 *
	 * @param class-string        $class_name Class whose constructor parameter is resolved.
	 * @param class-string        $dependency Non-instantiable interface or abstract class.
	 * @param ReflectionParameter $parameter  Reflected parameter.
	 * @return mixed Parameter default value.
	 * @throws FailedToMakeInstance If the parameter has no default or reading it fails.
	 */
	private function resolve_default_or_fail_interface(
		string $class_name,
		string $dependency,
		ReflectionParameter $parameter
	) {
		try {
			if ( $parameter->isDefaultValueAvailable() ) {
				return $parameter->getDefaultValue();
			}
		} catch ( Throwable $throwable ) {
			throw FailedToMakeInstance::for_unresolved_argument(
				$parameter->getName(),
				$class_name,
				$throwable
			);
		}

		throw FailedToMakeInstance::for_unresolved_interface( $dependency );
	}

	/**
	 * Resolve a given reflected argument by its name.
	 *
	 * @param class-string         $class_name Class to resolve the argument for.
	 * @param ReflectionParameter  $parameter  Argument to resolve by name.
	 * @param array<string, mixed> $arguments  Associative array of directly
	 *                                         provided arguments.
	 * @return mixed Resolved value of the argument.
	 * @throws FailedToMakeInstance If the argument could not be resolved.
	 */
	private function resolve_argument_by_name(
		string $class_name,
		ReflectionParameter $parameter,
		array $arguments
	) {
		$name = $parameter->getName();

		// The argument was directly provided to the make() call.
		if ( \array_key_exists( $name, $arguments ) ) {
			return $arguments[ $name ];
		}

		// Check if we have mapped this argument for the specific class.
		if ( \array_key_exists( $class_name, $this->argument_mappings )
			&& \array_key_exists( $name, $this->argument_mappings[ $class_name ] ) ) {
			return $this->argument_mappings[ $class_name ][ $name ];
		}

		// No argument found for the class, check if we have a global value.
		if ( \array_key_exists( $name, $this->argument_mappings[ self::GLOBAL_ARGUMENTS ] ) ) {
			return $this->argument_mappings[ self::GLOBAL_ARGUMENTS ][ $name ];
		}

		// No provided argument found, check if it has a default value.
		try {
			if ( $parameter->isDefaultValueAvailable() ) {
				return $parameter->getDefaultValue();
			}
		} catch ( Throwable $throwable ) {
			throw FailedToMakeInstance::for_unresolved_argument( $name, $class_name, $throwable );
		}

		// Out of options, fail with an exception.
		throw FailedToMakeInstance::for_unresolved_argument( $name, $class_name );
	}

	/**
	 * Check whether a delegate exists for a given class.
	 *
	 * @param class-string $class_name Class to check for a delegate.
	 * @return bool Whether a delegate exists.
	 */
	private function has_delegate( string $class_name ): bool {
		return \array_key_exists( $class_name, $this->delegates );
	}

	/**
	 * Get the delegate for a given class.
	 *
	 * @param class-string $class_name Class to get the delegate for.
	 * @return callable Delegate.
	 * @throws FailedToMakeInstance If the delegate could not be found.
	 */
	private function get_delegate( string $class_name ): callable {
		if ( ! $this->has_delegate( $class_name ) ) {
			throw FailedToMakeInstance::for_invalid_delegate( $class_name );
		}

		return $this->delegates[ $class_name ];
	}

	/**
	 * Make an object instance through the delegate of a given class.
	 *
	 * The delegate receives the resolved class name, this injector (for
	 * compositional construction), and any direct arguments passed to make().
	 * Callables accepting fewer parameters ignore the trailing arguments.
	 *
	 * The delegate is configuration from outside, so what it returns is
	 * checked: whoever asked for the class relies on getting an instance of it
	 * (principle 9).
	 *
	 * @param class-string         $class_name Class to make an object instance out of.
	 * @param array<string, mixed> $arguments  Optional. Additional arguments passed to make().
	 * @return object Instance of the class.
	 * @throws FailedToMakeInstance If the delegate returns no instance of the
	 *                              class.
	 */
	private function make_with_delegate( string $class_name, array $arguments = [] ): object {
		$delegate = $this->get_delegate( $class_name );
		$arity    = $this->get_delegate_arity( $class_name, $delegate );

		if ( $arity >= 3 ) {
			$object = $delegate( $class_name, $this, $arguments );
		} elseif ( 2 === $arity ) {
			$object = $delegate( $class_name, $this );
		} else {
			$object = $delegate( $class_name );
		}

		if ( ! $object instanceof $class_name ) {
			throw FailedToMakeInstance::for_invalid_delegate_result( $class_name, $object );
		}

		return $object;
	}

	/**
	 * Inspect and cache how many parameters a delegate accepts so 0/1-argument
	 * callables and mocked functions still receive only the class name while
	 * 2/3-argument delegates receive the injector and direct arguments.
	 *
	 * @param class-string $class_name Class the delegate is registered for.
	 * @param callable     $delegate   Delegate callable.
	 * @return int Effective parameter count (3 for variadic callables).
	 */
	private function get_delegate_arity( string $class_name, callable $delegate ): int {
		if ( \array_key_exists( $class_name, $this->delegate_arities ) ) {
			return $this->delegate_arities[ $class_name ];
		}

		$reflection                            = new ReflectionFunction( Closure::fromCallable( $delegate ) );
		$arity                                 = $reflection->isVariadic() ? 3 : $reflection->getNumberOfParameters();
		$this->delegate_arities[ $class_name ] = $arity;

		return $arity;
	}

	/**
	 * Get the reflection for a class or throw an exception.
	 *
	 * @param class-string $class_name Class to get the reflection for.
	 * @return ReflectionClass<object> Class reflection.
	 * @throws FailedToMakeInstance If the class could not be reflected.
	 */
	private function get_class_reflection( string $class_name ): ReflectionClass {
		if ( \array_key_exists( $class_name, $this->class_reflections ) ) {
			return $this->class_reflections[ $class_name ];
		}

		try {
			$reflection = $this->create_class_reflection( $class_name );
		} catch ( Throwable $throwable ) {
			throw FailedToMakeInstance::for_unreflectable_class( $class_name, $throwable );
		}

		// Validate outside the catch so this precise failure is not translated again.
		if ( $reflection->getName() !== $class_name ) {
			throw FailedToMakeInstance::for_invalid_reflection( $class_name );
		}

		$this->class_reflections[ $class_name ] = $reflection;

		return $reflection;
	}

	/**
	 * Create native reflection, which may fail while autoloading the class.
	 *
	 * @param class-string $class_name Class to reflect upon.
	 * @return ReflectionClass<object> Native class reflection.
	 */
	private function create_class_reflection( string $class_name ): ReflectionClass {
		return new ReflectionClass( $class_name );
	}

	/**
	 * Get a fallback instantiator in case none was provided.
	 *
	 * @return Instantiator Simplistic fallback instantiator.
	 */
	private function get_fallback_instantiator(): Instantiator {
		return new class() implements Instantiator {

			/**
			 * Make an object instance out of an interface or class.
			 *
			 * @param class-string         $class_name   Class to make an object instance out of.
			 * @param array<string, mixed> $dependencies Optional. Dependencies of the class.
			 * @return object Instantiated object.
			 */
			public function instantiate( string $class_name, array $dependencies = [] ): object {
				return new $class_name( ...$dependencies );
			}
		};
	}
}
