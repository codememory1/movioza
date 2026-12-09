<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Identity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Movioza\MediaProcessing\Infrastructure\Identity\PostgresDownloadIDGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostgresDownloadIDGeneratorTest extends TestCase
{
    private Connection $connection;
    private PostgresDownloadIDGenerator $postgresDownloadIdGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->postgresDownloadIdGenerator = new PostgresDownloadIDGenerator(
            $this->connection,
            'media_processing_download_id_seq'
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function nextReturnValueAsInteger(): void
    {
        $this->connection
            ->expects(self::once())
            ->method('fetchOne')
            ->with('SELECT nextval(CAST(:sequence AS regclass))', ['sequence' => 'media_processing_download_id_seq'])
            ->willReturn('123');

        self::assertSame(123, $this->postgresDownloadIdGenerator->next());
    }
}
