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

namespace Teknoo\Tests\East\Foundation;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use DI\Container;
use DI\ContainerBuilder;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Teknoo\East\Foundation\Client\ClientInterface;
use Teknoo\East\Foundation\Command\Executor;
use Teknoo\East\Foundation\Extension\Manager as ExtensionManager;
use Teknoo\East\Foundation\Extension\ManagerInterface as ExtensionManagerInterface;
use Teknoo\East\Foundation\Liveness\PingService;
use Teknoo\East\Foundation\Liveness\PingServiceInterface;
use Teknoo\East\Foundation\Liveness\TimeoutService;
use Teknoo\East\Foundation\Liveness\TimeoutServiceInterface;
use Teknoo\East\Foundation\Manager\Manager;
use Teknoo\East\Foundation\Manager\ManagerInterface;
use Teknoo\East\Foundation\Normalizer\Object\SchemaDescriber;
use Teknoo\East\Foundation\Processor\LoopDetector;
use Teknoo\East\Foundation\Processor\LoopDetectorInterface;
use Teknoo\East\Foundation\Processor\Processor;
use Teknoo\East\Foundation\Processor\ProcessorPlan;
use Teknoo\East\Foundation\Processor\ProcessorPlanInterface;
use Teknoo\East\Foundation\Processor\ProcessorInterface;
use Teknoo\East\Foundation\Processor\ProcessorRecipeInterface;
use Teknoo\East\Foundation\Recipe\Recipe;
use Teknoo\East\Foundation\Recipe\Plan;
use Teknoo\East\Foundation\Recipe\PlanInterface;
use Teknoo\East\Foundation\Recipe\RecipeInterface;
use Teknoo\East\Foundation\Router\ResultInterface;
use Teknoo\East\Foundation\Router\RouterInterface;
use Teknoo\East\Foundation\Time\Backend\BackendInterface;
use Teknoo\East\Foundation\Time\Backend\Cooperative\TimerService as CooperativeTimerService;
use Teknoo\East\Foundation\Time\Backend\Pcntl\TimerService as PcntlTimerService;
use Teknoo\East\Foundation\Time\DatesService;
use Teknoo\East\Foundation\Time\TimerService;
use Teknoo\East\Foundation\Time\TimerServiceInterface;

use function DI\add;

/**
 * Class DefinitionProviderTest.
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
class ContainerTest extends TestCase
{
    protected function buildContainer(): Container
    {
        return include __DIR__ . '/../../src/generator.php';
    }

    public function testCreateManager(): void
    {
        $container = $this->buildContainer();
        $container->set(LoggerInterface::class, $this->createStub(LoggerInterface::class));
        $container->set(RouterInterface::class, $this->createStub(RouterInterface::class));
        $manager1 = $container->get(Manager::class);
        $manager2 = $container->get(ManagerInterface::class);

        $this->assertInstanceOf(
            Manager::class,
            $manager1
        );

        $this->assertInstanceOf(
            Manager::class,
            $manager2
        );

        $this->assertSame($manager1, $manager2);
    }

    public function testCreateProcessor(): void
    {
        $container = $this->buildContainer();
        $container->set(LoggerInterface::class, $this->createStub(LoggerInterface::class));
        $manager = $this->createStub(ManagerInterface::class);
        $container->set(ManagerInterface::class, $manager);
        $processor1 = $container->get(ProcessorInterface::class);
        $processor2 = $container->get(Processor::class);

        $this->assertInstanceOf(
            Processor::class,
            $processor1
        );

        $this->assertInstanceOf(
            Processor::class,
            $processor2
        );

        $this->assertSame($processor1, $processor2);
    }

    /**
     * @param array<string, mixed> $parsedBody
     * @param array<string, mixed> $expectedParameters
     */
    private function executeProcessorFromContainer(
        Container $container,
        array $parsedBody,
        array $expectedParameters,
    ): void {
        $clientMock = $this->createMock(ClientInterface::class);
        $clientMock->expects($this->once())->method('mustSendAResponse');
        $clientMock->expects($this->once())->method('sendAResponseIsOptional');

        $requestMock = $this->createStub(ServerRequestInterface::class);
        $requestMock->method('getAttributes')->willReturn([]);
        $requestMock->method('getParsedBody')->willReturn($parsedBody);
        $requestMock->method('getQueryParams')->willReturn([]);

        $routerResult = $this->createStub(ResultInterface::class);
        $routerResult->method('getController')->willReturn($controller = new class {
            public function __invoke(): void
            {
            }
        });

        $manager = $this->createMock(ManagerInterface::class);
        $manager->expects($this->once())
            ->method('updateWorkPlan')
            ->with(
                [
                    ClientInterface::class => $clientMock,
                    MessageInterface::class => $requestMock,
                    ManagerInterface::class => $manager,
                    'request' => $requestMock,
                    ProcessorInterface::WORK_PLAN_CONTROLLER_KEY => $controller,
                ] + $expectedParameters
            );

        $this->assertInstanceOf(
            ProcessorInterface::class,
            $container->get(ProcessorInterface::class)->execute(
                $clientMock,
                $requestMock,
                $manager,
                $routerResult
            )
        );
    }

    public function testCreateProcessorWithDefaultProtectedParameters(): void
    {
        $container = $this->buildContainer();

        $this->executeProcessorFromContainer(
            $container,
            [
                'foo' => 'body',
                'formOptions' => ['csrf_protection' => false],
                'errorCode' => 500,
                'errorMessage' => 'body',
                'workPlanKey' => 'body',
                'constructorArguments' => ['body'],
            ],
            [
                'foo' => 'body',
            ],
        );
    }

    public function testDefaultProtectedParameters(): void
    {
        // The Symfony router reads this entry too, exported by the bridge as a parameter
        $this->assertSame(
            ['formOptions', 'errorCode', 'errorMessage', 'workPlanKey', 'constructorArguments'],
            $this->buildContainer()->get('teknoo.east.processor.protected_parameters'),
        );
    }

    public function testCreateProcessorWithCustomProtectedParameters(): void
    {
        $container = $this->buildContainer();
        $container->set('teknoo.east.processor.protected_parameters', ['custom']);

        $this->executeProcessorFromContainer(
            $container,
            [
                'foo' => 'body',
                'custom' => 'body',
                'formOptions' => ['csrf_protection' => false],
            ],
            [
                'foo' => 'body',
                'formOptions' => ['csrf_protection' => false],
            ],
        );
    }

    public function testCreateProcessorWithProtectedParametersNotAnArray(): void
    {
        $container = $this->buildContainer();
        $container->set('teknoo.east.processor.protected_parameters', 'formOptions');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('teknoo.east.processor.error.protected_parameters.must_array');

        $container->get(ProcessorInterface::class);
    }

    public function testCreateProcessorWithProtectedParametersNotStrings(): void
    {
        $container = $this->buildContainer();
        $container->set('teknoo.east.processor.protected_parameters', ['formOptions', 123]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('teknoo.east.processor.error.protected_parameters.must_string');

        $container->get(ProcessorInterface::class);
    }

    public function testLoopDetector(): void
    {
        $container = $this->buildContainer();
        $loopDetector1 = $container->get(LoopDetectorInterface::class);
        $loopDetector2 = $container->get(LoopDetector::class);

        $this->assertInstanceOf(
            LoopDetector::class,
            $loopDetector1
        );

        $this->assertInstanceOf(
            LoopDetector::class,
            $loopDetector2
        );

        $this->assertSame($loopDetector1, $loopDetector2);
    }

    public function testProcessorRecipe(): void
    {
        $container = $this->buildContainer();
        $recipe = $container->get(ProcessorRecipeInterface::class);

        $this->assertInstanceOf(
            ProcessorRecipeInterface::class,
            $recipe
        );
    }

    public function testRecipe(): void
    {
        $container = $this->buildContainer();
        $recipe1 = $container->get(Recipe::class);
        $recipe2 = $container->get(RecipeInterface::class);

        $this->assertInstanceOf(
            Recipe::class,
            $recipe1
        );

        $this->assertInstanceOf(
            Recipe::class,
            $recipe2
        );

        $this->assertSame($recipe1, $recipe2);
    }

    public function testProcessorPlan(): void
    {
        $container = $this->buildContainer();
        $plan1 = $container->get(ProcessorPlan::class);
        $plan2 = $container->get(ProcessorPlanInterface::class);

        $this->assertInstanceOf(
            ProcessorPlan::class,
            $plan1
        );

        $this->assertInstanceOf(
            ProcessorPlan::class,
            $plan2
        );

        $this->assertSame($plan1, $plan2);
    }

    public function testRecipePlan(): void
    {
        $container = $this->buildContainer();
        $container->set(LoggerInterface::class, $this->createStub(LoggerInterface::class));
        $container->set(RouterInterface::class, $this->createStub(RouterInterface::class));
        $plan1 = $container->get(Plan::class);
        $plan2 = $container->get(PlanInterface::class);

        $this->assertInstanceOf(
            Plan::class,
            $plan1
        );

        $this->assertInstanceOf(
            Plan::class,
            $plan2
        );

        $this->assertSame($plan1, $plan2);
    }

    public function testDatesService(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            DatesService::class,
            $container->get(DatesService::class)
        );
    }

    public function testSchemaDescriber(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            SchemaDescriber::class,
            $container->get(SchemaDescriber::class)
        );
    }

    public function testTimerService(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            TimerService::class,
            $container->get(TimerService::class)
        );
        $this->assertInstanceOf(
            TimerServiceInterface::class,
            $container->get(TimerServiceInterface::class)
        );
    }

    public function testTimerBackends(): void
    {
        $container = $this->buildContainer();

        $backends = $container->get('teknoo.east.foundation.time.timer.backends');
        $this->assertIsArray($backends);
        $this->assertCount(1, $backends);
        $this->assertInstanceOf(PcntlTimerService::class, $backends[0]);

        $this->assertInstanceOf(
            CooperativeTimerService::class,
            $container->get('teknoo.east.foundation.time.timer.fallback_backend')
        );
        $this->assertInstanceOf(
            PcntlTimerService::class,
            $container->get(PcntlTimerService::class)
        );
        $this->assertInstanceOf(
            CooperativeTimerService::class,
            $container->get(CooperativeTimerService::class)
        );
    }

    public function testAddCustomTimerBackend(): void
    {
        $custom = $this->createStub(BackendInterface::class);

        $containerDefinition = new ContainerBuilder();
        $containerDefinition->addDefinitions(__DIR__ . '/../../src/di.php');
        $containerDefinition->addDefinitions([
            'teknoo.east.foundation.time.timer.backends' => add([$custom]),
        ]);
        $container = $containerDefinition->build();

        $backends = $container->get('teknoo.east.foundation.time.timer.backends');
        $this->assertIsArray($backends);
        $this->assertCount(2, $backends);
        $this->assertInstanceOf(PcntlTimerService::class, $backends[0]);
        $this->assertSame($custom, $backends[1]);
    }

    public function testTimerServiceUsesBackendsFromContainer(): void
    {
        $callback = static function (): void {
        };

        $custom = $this->createMock(BackendInterface::class);
        $custom->expects($this->once())->method('isAvailable')->willReturn(true);
        $custom->expects($this->once())
            ->method('register')
            ->with(5, 'foo', $callback)
            ->willReturnSelf();

        $container = $this->buildContainer();
        $container->set('teknoo.east.foundation.time.timer.backends', [$custom]);

        $container->get(TimerServiceInterface::class)->register(
            seconds: 5,
            timerId: 'foo',
            callback: $callback,
        );
    }

    public function testPingService(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            PingService::class,
            $container->get(PingService::class)
        );
        $this->assertInstanceOf(
            PingServiceInterface::class,
            $container->get(PingServiceInterface::class)
        );
    }

    public function testTimeoutService(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            TimeoutService::class,
            $container->get(TimeoutService::class)
        );
        $this->assertInstanceOf(
            TimeoutServiceInterface::class,
            $container->get(TimeoutServiceInterface::class)
        );
    }

    public function testExecutor(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            Executor::class,
            $container->get(Executor::class)
        );
    }

    public function testExtensionManagerInterface(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            ExtensionManagerInterface::class,
            $container->get(ExtensionManagerInterface::class)
        );
    }

    public function testExtensionManager(): void
    {
        $container = $this->buildContainer();
        $this->assertInstanceOf(
            ExtensionManager::class,
            $container->get(ExtensionManager::class)
        );
    }
}
