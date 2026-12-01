<?php

/**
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

namespace Teknoo\Tests\East\Foundation\Normalizer\Object;

use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Teknoo\East\Foundation\Normalizer\EastNormalizerInterface;
use Teknoo\East\Foundation\Normalizer\Object\SchemaDescriber;
use Teknoo\Recipe\Promise\Promise;
use Teknoo\Tests\East\Support\Normalization\SchemaDescriberChildFixture;
use Teknoo\Tests\East\Support\Normalization\SchemaDescriberFixture;
use Teknoo\Tests\East\Support\Normalization\SchemaDescriberWithoutAttributesFixture;
use Teknoo\Tests\East\Support\Normalization\SchemaDescriberWithTraitFixture;
use stdClass;
use Throwable;

use function array_keys;
use function json_encode;

/**
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
#[CoversClass(SchemaDescriber::class)]
class SchemaDescriberTest extends TestCase
{
    /**
     * @param string[] $groups
     * @return array<string, mixed>|stdClass|Throwable
     */
    private function describe(string $className, array $groups): array|stdClass|Throwable
    {
        /** @var Promise<array<string, mixed>|stdClass, array<string, mixed>|stdClass|Throwable, mixed> $promise */
        $promise = new Promise(
            static fn (array|stdClass $schema): array|stdClass => $schema,
            static fn (Throwable $error): Throwable => $error,
        );

        self::assertInstanceOf(
            SchemaDescriber::class,
            (new SchemaDescriber())->describe($className, $groups, $promise),
        );

        return $promise->fetchResult();
    }

    /**
     * @return array<string, mixed>
     */
    private function nestedWithoutOwner(): array
    {
        return [
            'type' => ['object', 'null'],
            'properties' => [
                'code' => ['type' => 'string'],
                'owner' => new stdClass(),
            ],
            'required' => ['code', 'owner'],
        ];
    }

    public function testDescribeWithApiGroup(): void
    {
        self::assertEquals(
            [
                'type' => 'object',
                'properties' => [
                    '@class' => ['type' => 'string', 'const' => SchemaDescriberFixture::class],
                    'ratio' => ['type' => 'number'],
                    'enabled' => ['type' => 'boolean'],
                    'updatedAt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'createdAt' => ['type' => 'string', 'format' => 'date-time'],
                    'status' => ['type' => 'string', 'enum' => ['active', 'disabled']],
                    'level' => ['type' => ['integer', 'null'], 'enum' => [1, 2, null]],
                    'nested' => $this->nestedWithoutOwner(),
                    'previous' => new stdClass(),
                    'reference' => ['anyOf' => [['type' => 'string'], ['type' => 'integer']]],
                    'optionalReference' => [
                        'anyOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'null']],
                    ],
                    'mixedUnion' => new stdClass(),
                    'label' => ['type' => 'string'],
                    'lines' => ['type' => 'integer'],
                    'origin' => new stdClass(),
                    'description' => ['type' => ['string', 'null']],
                    'kind' => ['type' => 'string', 'const' => 'constant value'],
                    'exported' => new stdClass(),
                    'masked' => ['type' => 'string'],
                    'tags' => new stdClass(),
                ],
                'required' => [
                    '@class',
                    'ratio',
                    'enabled',
                    'updatedAt',
                    'createdAt',
                    'status',
                    'level',
                    'nested',
                    'previous',
                    'reference',
                    'optionalReference',
                    'mixedUnion',
                    'label',
                    'lines',
                    'origin',
                    'description',
                    'kind',
                    'exported',
                    'masked',
                    'tags',
                ],
            ],
            $this->describe(SchemaDescriberFixture::class, ['api']),
        );
    }

    public function testFreeSchemasAreEncodedAsJsonObjects(): void
    {
        $schema = $this->describe(SchemaDescriberFixture::class, ['api']);
        self::assertIsArray($schema);
        self::assertIsArray($schema['properties']);

        self::assertSame(
            '{"type":["object","null"],"properties":{"code":{"type":"string"},"owner":{}},"required":["code","owner"]}',
            json_encode($schema['properties']['nested']),
        );
        self::assertSame('{}', json_encode($this->describe(SchemaDescriberWithoutAttributesFixture::class, ['api'])));
    }

    public function testDescribeWithCrudGroupKeepsTheLastPropertyOfAName(): void
    {
        self::assertSame(
            [
                'type' => 'object',
                'properties' => [
                    '@class' => ['type' => 'string', 'const' => SchemaDescriberFixture::class],
                    'name' => ['type' => 'string'],
                    'count' => ['type' => ['integer', 'null']],
                ],
                'required' => ['@class', 'name', 'count'],
            ],
            $this->describe(SchemaDescriberFixture::class, ['crud']),
        );
    }

    public function testDescribedKeysAreTheKeysExportedByAutoTrait(): void
    {
        $schema = $this->describe(SchemaDescriberFixture::class, ['api']);
        self::assertIsArray($schema);
        self::assertIsArray($schema['properties']);

        $normalizer = $this->createMock(EastNormalizerInterface::class);
        $normalizer->expects($this->once())
            ->method('injectData')
            ->with(
                self::callback(
                    static fn (array $data): bool => array_keys($schema['properties']) === array_keys($data)
                )
            );

        (new SchemaDescriberFixture())->exportToMeData($normalizer, ['groups' => ['api']]);
    }

    public function testDescribeASubClassWithoutAutoTraitAsItsParent(): void
    {
        $schema = $this->describe(SchemaDescriberChildFixture::class, ['api']);

        self::assertIsArray($schema);
        self::assertSame(
            ['type' => 'string', 'const' => SchemaDescriberFixture::class],
            $schema['properties']['@class'] ?? null,
        );
        self::assertArrayNotHasKey('childOnly', $schema['properties']);
    }

    public function testDescribeAClassUsingAutoTraitThroughATrait(): void
    {
        $schema = $this->describe(SchemaDescriberWithTraitFixture::class, ['api']);

        self::assertIsArray($schema);
        self::assertSame(['code', 'owner'], $schema['required']);
        self::assertSame(['type' => 'string'], $schema['properties']['code'] ?? null);
        self::assertSame(['object', 'null'], $schema['properties']['owner']['type'] ?? null);
        //The fixture refers back to this class: the cycle is not described again
        self::assertEquals(new stdClass(), $schema['properties']['owner']['properties']['nested'] ?? null);
    }

    public function testDescribeWithoutGroupsUsesTheDefaultGroup(): void
    {
        self::assertSame(
            [
                'type' => 'object',
                'properties' => [
                    '@class' => ['type' => 'string', 'const' => SchemaDescriberWithTraitFixture::class],
                ],
                'required' => ['@class'],
            ],
            $this->describe(SchemaDescriberWithTraitFixture::class, []),
        );
    }

    public function testDescribeWithAGroupWithoutData(): void
    {
        self::assertSame(
            ['type' => 'object'],
            $this->describe(SchemaDescriberWithTraitFixture::class, ['other']),
        );
    }

    public function testDescribeAClassWithoutAttributes(): void
    {
        self::assertEquals(
            new stdClass(),
            $this->describe(SchemaDescriberWithoutAttributesFixture::class, ['api']),
        );
    }

    public function testDescribeAMissingClass(): void
    {
        $error = $this->describe('Foo\\Missing', ['api']);

        self::assertInstanceOf(DomainException::class, $error);
        self::assertSame("The class 'Foo\\Missing' does not exist", $error->getMessage());
    }
}
