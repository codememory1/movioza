<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Doctrine\Transaction;

use Doctrine\ORM\EntityManagerInterface;
use Movioza\Shared\Infrastructure\Doctrine\Transaction\DoctrineTransactionManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineTransactionManagerTest extends TestCase
{
    private EntityManagerInterface $em;
    private DoctrineTransactionManager $tm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->tm = new DoctrineTransactionManager($this->em);
    }

    #[Test]
    public function transactionWrapperIsCalled(): void
    {
        $this->em
            ->expects(self::once())
            ->method('wrapInTransaction');

        $this->tm->transactional(function (): void {});
    }

    #[Test]
    public function returnsOperationResult(): void
    {
        $operation = static fn (): string => 'success';

        $this->em
            ->expects(self::once())
            ->method('wrapInTransaction')
            ->with(self::isCallable())
            ->willReturnCallback(static fn (callable $callback): mixed => $callback());

        self::assertSame('success', $this->tm->transactional($operation));
    }
}
