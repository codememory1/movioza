<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Identity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Movioza\MediaProcessing\Infrastructure\Identity\PostgresDownloadSourceIDGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostgresDownloadSourceIDGeneratorTest extends TestCase
{
    private Connection $connection;
    private PostgresDownloadSourceIDGenerator $postgresDownloadSourceIdGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->postgresDownloadSourceIdGenerator = new PostgresDownloadSourceIDGenerator(
            $this->connection,
            'media_processing_download_source_id_seq'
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
            ->with('SELECT nextval(CAST(:sequence AS regclass))', ['sequence' => 'media_processing_download_source_id_seq'])
            ->willReturn('123');

        self::assertSame(123, $this->postgresDownloadSourceIdGenerator->next());
    }
}
