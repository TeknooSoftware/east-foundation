<?php

/*
 * East Foundation.
 *
 * LICENSE
 *
 * This source file is subject to the 3-Clause BSD license
 * it is available in LICENSE file at the root of this package
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to richard@teknoo.software so we can send you a copy immediately.
 *
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 *
 * @link        https://teknoo.software/east-collection/foundation Project website
 *
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */

declare(strict_types=1);

namespace Teknoo\East\Foundation\Normalizer\Object;

use BackedEnum;
use Closure;
use DateTimeInterface;
use DomainException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use stdClass;
use Teknoo\Recipe\Promise\PromiseInterface;

use function array_intersect;
use function array_keys;
use function array_shift;
use function class_exists;
use function in_array;
use function is_a;
use function is_string;

/**
 * Service to describe with a JSON Schema the data that an object with `AutoTrait` exports for some groups.
 * It reads the attributes `Normalize` and `ClassGroup` with the rules of `AutoTrait`. A type that it cannot find
 * gives an empty `stdClass`: a schema that accepts all values, encoded as an empty JSON object.
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
class SchemaDescriber
{
    /**
     * @param string[] $groups an empty list is the group `default`, like `AutoTrait` without groups in its context
     * @param PromiseInterface<array<string, mixed>|stdClass, mixed> $promise
     */
    public function describe(string $className, array $groups, PromiseInterface $promise): self
    {
        if (!class_exists($className)) {
            $promise->fail(new DomainException("The class '$className' does not exist"));

            return $this;
        }

        if (empty($groups)) {
            $groups = ['default'];
        }

        $schema = $this->describeClass(new ReflectionClass($className), $groups, []);
        if ([] === $schema) {
            $promise->success(new stdClass());

            return $this;
        }

        $promise->success($schema);

        return $this;
    }

    /**
     * @param ReflectionClass<covariant object> $reflectionClass
     * @param string[] $groups
     * @param string[] $describedClasses
     * @return array<string, mixed>
     */
    private function describeClass(ReflectionClass $reflectionClass, array $groups, array $describedClasses): array
    {
        //AutoTrait reads the class that uses it (`self::class`), not the class of the object
        $exportingClass = null;
        $parentClass = $reflectionClass;
        while (false !== $parentClass && null === $exportingClass) {
            $traits = $parentClass->getTraits();
            while (null === $exportingClass && !empty($traits)) {
                $trait = array_shift($traits);
                if (AutoTrait::class === $trait->getName()) {
                    $exportingClass = $parentClass;
                }

                foreach ($trait->getTraits() as $usedTrait) {
                    $traits[] = $usedTrait;
                }
            }

            $parentClass = $parentClass->getParentClass();
        }

        $usesAutoTrait = null !== $exportingClass;
        $exportingClass ??= $reflectionClass;

        $className = $exportingClass->getName();
        if (in_array($className, $describedClasses, true)) {
            //Recursive data: the nested schema is not described again
            return [];
        }

        $describedClasses[] = $className;

        $classGroups = ['default'];
        $attributes = $exportingClass->getAttributes(ClassGroup::class, ReflectionAttribute::IS_INSTANCEOF);
        foreach ($attributes as $attribute) {
            $classGroups = $attribute->newInstance()->classGroups;
        }

        $properties = [];
        if (!empty(array_intersect($classGroups, $groups))) {
            $properties['@class'] = ['type' => 'string', 'const' => $className];
        }

        //Like AutoTrait, the last property exported with a name replaces the previous ones
        $configurations = [];
        foreach ($exportingClass->getProperties() as $reflectionProperty) {
            $attributes = $reflectionProperty->getAttributes(Normalize::class, ReflectionAttribute::IS_INSTANCEOF);
            foreach ($attributes as $attribute) {
                $normalize = $attribute->newInstance();
                $configurations[$normalize->name ?? $reflectionProperty->getName()] = [
                    'groups' => $normalize->groups,
                    'loader' => $normalize->loader,
                    'type' => $reflectionProperty->getType(),
                ];
            }
        }

        if (empty($configurations) && !$usesAutoTrait) {
            //Not a class with the attributes of the normalizer: its data are unknown
            return [];
        }

        foreach ($configurations as $name => $configuration) {
            if (empty(array_intersect($configuration['groups'], $groups))) {
                continue;
            }

            //Without loader, or with `@lazy`, the value is the property
            $type = $configuration['type'];
            $loader = $configuration['loader'];

            if (is_string($loader) && '@lazy' !== $loader && $exportingClass->hasMethod($loader)) {
                $type = $exportingClass->getMethod($loader)->getReturnType();
            }

            if (is_string($loader) && '@lazy' !== $loader && !$exportingClass->hasMethod($loader)) {
                //AutoTrait exports this string as the value
                $properties[$name] = ['type' => 'string', 'const' => $loader];

                continue;
            }

            if ($loader instanceof Closure) {
                //AutoTrait calls a closure given to the attribute
                $type = (new ReflectionFunction($loader))->getReturnType();
            }

            if (null !== $loader && !is_string($loader) && !$loader instanceof Closure) {
                //AutoTrait exports another callable as it is
                $type = null;
            }

            $propertySchema = $this->describeType($type, $exportingClass, $groups, $describedClasses);
            if ([] === $propertySchema) {
                $propertySchema = new stdClass();
            }

            $properties[$name] = $propertySchema;
        }

        if (empty($properties)) {
            return ['type' => 'object'];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
        ];
    }

    /**
     * @param ReflectionClass<covariant object> $declaringClass
     * @param string[] $groups
     * @param string[] $describedClasses
     * @return array<string, mixed>
     */
    private function describeType(
        ?ReflectionType $type,
        ReflectionClass $declaringClass,
        array $groups,
        array $describedClasses,
    ): array {
        if ($type instanceof ReflectionUnionType) {
            $schemas = [];
            foreach ($type->getTypes() as $subType) {
                $schema = $this->describeType($subType, $declaringClass, $groups, $describedClasses);
                if (empty($schema)) {
                    return [];
                }

                $schemas[] = $schema;
            }

            return ['anyOf' => $schemas];
        }

        if (!$type instanceof ReflectionNamedType) {
            return [];
        }

        $typeName = $type->getName();
        if ('self' === $typeName || 'static' === $typeName) {
            $typeName = $declaringClass->getName();
        }

        $schema = match ($typeName) {
            'string' => ['type' => 'string'],
            'int' => ['type' => 'integer'],
            'float' => ['type' => 'number'],
            'bool', 'true', 'false' => ['type' => 'boolean'],
            'null' => ['type' => 'null'],
            default => [],
        };

        if (is_a($typeName, DateTimeInterface::class, true)) {
            $schema = ['type' => 'string', 'format' => 'date-time'];
        }

        if (is_a($typeName, BackedEnum::class, true)) {
            $reflectionEnum = new ReflectionEnum($typeName);
            $values = [];
            foreach ($reflectionEnum->getCases() as $case) {
                $values[] = $case->getBackingValue();
            }

            if ($type->allowsNull()) {
                $values[] = null;
            }

            $schema = ['type' => 'string', 'enum' => $values];
            if ('int' === (string) $reflectionEnum->getBackingType()) {
                $schema['type'] = 'integer';
            }
        }

        if (is_a($typeName, NormalizableInterface::class, true)) {
            $schema = $this->describeClass(new ReflectionClass($typeName), $groups, $describedClasses);
        }

        if (isset($schema['type']) && 'null' !== $schema['type'] && $type->allowsNull()) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        return $schema;
    }
}
