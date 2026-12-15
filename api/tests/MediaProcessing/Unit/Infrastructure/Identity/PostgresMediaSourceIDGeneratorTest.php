<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Identity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Movioza\MediaProcessing\Infrastructure\Identity\PostgresMediaSourceIDGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostgresMediaSourceIDGeneratorTest extends TestCase
{
    private Connection $connection;
    private PostgresMediaSourceIDGenerator $postgresMediaSourceIDGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->postgresMediaSourceIDGenerator = new PostgresMediaSourceIDGenerator(
            $this->connection,
            'media_processing_media_source_id_seq'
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
            ->with('SELECT nextval(CAST(:sequence AS regclass))', ['sequence' => 'media_processing_media_source_id_seq'])
            ->willReturn('123');

        self::assertSame(123, $this->postgresMediaSourceIDGenerator->next());
    }
}
