<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Cdn;

use Movioza\Shared\Application\Enum\CdnFileType;
use Movioza\Shared\Infrastructure\Cdn\CdnProviderInterface;
use Movioza\Shared\Infrastructure\Cdn\CdnUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CdnUrlGeneratorTest extends TestCase
{
    /**
     * @return iterable<string, array{CdnFileType}>
     */
    public static function fileTypes(): iterable
    {
        foreach (CdnFileType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[Test]
    #[DataProvider(methodName: 'fileTypes')]
    public function throwsExceptionWhenNoProviders(CdnFileType $type): void
    {
        $generator = new CdnUrlGenerator([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("No CDN provider found for type \"$type->value\".");

        $generator->generate($type, '/path/to/image.jpg', 3600, 10);
    }

    #[Test]
    public function throwExceptionWhenNoAvailableProvider(): void
    {
        $firstProvider = $this->createMock(CdnProviderInterface::class);
        $firstProvider
            ->expects(self::once())
            ->method('supports')
            ->with(CdnFileType::VIDEO)
            ->willReturn(false);
        $firstProvider
            ->expects(self::never())
            ->method('generate');

        $secondProvider = $this->createMock(CdnProviderInterface::class);
        $secondProvider
            ->expects(self::once())
            ->method('supports')
            ->with(CdnFileType::VIDEO)
            ->willReturn(false);
        $secondProvider
            ->expects(self::never())
            ->method('generate');

        $generator = new CdnUrlGenerator([$firstProvider, $secondProvider]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(sprintf('No CDN provider found for type "%s".', CdnFileType::VIDEO->value));

        $generator->generate(CdnFileType::VIDEO, '/path/to/image.jpg', 3600, 10);
    }

    #[Test]
    #[TestWith([1, 1])]
    #[TestWith([2, 2])]
    #[TestWith([3, 0])]
    #[TestWith([4, 1])]
    #[TestWith([5, 2])]
    #[TestWith([6, 0])]
    public function selectsStableProvider(int $stableId, int $expectedProvider): void
    {
        $cdnHost = 'https://cdn.example.com';
        $path = '/path/to/image.jpg';
        $providers = [];

        for ($i = 0; $i < 3; $i++) {
            $provider = $this->createMock(CdnProviderInterface::class);

            $provider
                ->expects(self::once())
                ->method('supports')
                ->with(CdnFileType::VIDEO)
                ->willReturn(true);

            $providers[] = $provider;
        }

        $generator = new CdnUrlGenerator($providers);

        foreach ($providers as $index => $provider) {
            if ($index === $expectedProvider) {
                $provider
                    ->expects(self::once())
                    ->method('generate')
                    ->with(CdnFileType::VIDEO, $path, 3600)
                    ->willReturn(sprintf('%s/%s', $cdnHost, ltrim($path, '/')));
            } else {
                $provider
                    ->expects(self::never())
                    ->method('generate');
            }
        }

        self::assertSame(
            sprintf('%s/%s', $cdnHost, ltrim($path, '/')),
            $generator->generate(CdnFileType::VIDEO, $path, 3600, $stableId)
        );
    }
}
