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

namespace Teknoo\Tests\East\Support\Normalization;

use DateTimeImmutable;
use DateTimeInterface;
use Teknoo\East\Foundation\Normalizer\Object\AutoTrait;
use Teknoo\East\Foundation\Normalizer\Object\ClassGroup;
use Teknoo\East\Foundation\Normalizer\Object\Normalize;
use Teknoo\East\Foundation\Normalizer\Object\NormalizableInterface;

#[ClassGroup('api', 'crud')]
class SchemaDescriberFixture implements NormalizableInterface
{
    use AutoTrait;

    #[Normalize(['api', 'crud'])]
    protected string $name = 'foo';

    #[Normalize('crud')]
    protected ?int $count = null;

    #[Normalize('api')]
    protected float $ratio = 0.5;

    #[Normalize('api')]
    protected bool $enabled = true;

    #[Normalize('api')]
    protected ?DateTimeInterface $updatedAt = null;

    #[Normalize('api')]
    protected DateTimeImmutable $createdAt;

    #[Normalize('api')]
    protected SchemaDescriberStatusFixture $status = SchemaDescriberStatusFixture::Active;

    #[Normalize('api')]
    protected ?SchemaDescriberLevelFixture $level = null;

    #[Normalize('api')]
    protected ?SchemaDescriberWithTraitFixture $nested = null;

    #[Normalize('api')]
    protected ?self $previous = null;

    #[Normalize('api')]
    protected int|string $reference = 0;

    #[Normalize('api')]
    protected int|string|null $optionalReference = null;

    #[Normalize('api')]
    protected string|array $mixedUnion = '';

    #[Normalize('api', name: 'label')]
    protected string $title = 'bar';

    #[Normalize('api', loader: 'computeTotal')]
    protected array $lines = [];

    #[Normalize('api', loader: 'itself')]
    protected ?string $origin = null;

    #[Normalize('api', loader: '@lazy')]
    protected ?string $description = null;

    #[Normalize('api', loader: 'constant value')]
    protected string $kind = '';

    #[Normalize('api', loader: [SchemaDescriberFixture::class, 'export'])]
    protected string $exported = '';

    #[SchemaDescriberClosureLoaderFixture]
    protected array $masked = [];

    #[Normalize('api')]
    protected array $tags = [];

    #[Normalize('admin')]
    protected string $secret = 'secret';

    #[Normalize('crud', name: 'name')]
    protected string $displayName = 'Foo';

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable('2026-12-01');
    }

    public static function export(): string
    {
        return 'exported';
    }

    private function itself(): static
    {
        return $this;
    }

    private function computeTotal(): int
    {
        return 42;
    }
}
