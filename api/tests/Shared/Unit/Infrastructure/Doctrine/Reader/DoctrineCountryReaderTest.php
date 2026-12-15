<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Doctrine\Reader;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Movioza\Shared\Application\ReadModel\CountryView;
use Movioza\Shared\Infrastructure\Doctrine\Reader\DoctrineCountryReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineCountryReaderTest extends TestCase
{
    private Connection $connection;
    private QueryBuilder $qb;
    private Result $result;
    private DoctrineCountryReader $countryReader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->qb = $this->createMock(QueryBuilder::class);
        $this->result = $this->createMock(Result::class);
        $this->countryReader = new DoctrineCountryReader($this->connection);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnReadModelsWhenCountriesExistByIds(): void
    {
        $readModels = $this->findByIds([1, 2, 3], [
            ['id' => 1, 'name' => 'Georgia', 'code' => 'GE'],
            ['id' => 2, 'name' => 'Norway', 'code' => 'NW'],
            ['id' => 3, 'name' => 'Austria', 'code' => 'AT']
        ]);

        self::assertEquals([
            1 => new CountryView(1, 'Georgia', 'GE'),
            2 => new CountryView(2, 'Norway', 'NW'),
            3 => new CountryView(3, 'Austria', 'AT')
        ], $readModels);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnEmptyArrayWhenNoCountriesByIds(): void
    {
        self::assertSame([], $this->findByIds([999], []));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnReadModelWhenCountriesExist(): void
    {
        $readModels = $this->findAll([
            ['id' => 1, 'name' => 'Georgia', 'code' => 'GE'],
            ['id' => 2, 'name' => 'Norway', 'code' => 'NW'],
            ['id' => 3, 'name' => 'Austria', 'code' => 'AT']
        ]);

        self::assertEquals([
            new CountryView(1, 'Georgia', 'GE'),
            new CountryView(2, 'Norway', 'NW'),
            new CountryView(3, 'Austria', 'AT')
        ], $readModels);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnEmptyArrayWhenNoCountries(): void
    {
        self::assertSame([], $this->findAll([]));
    }

    /**
     * @throws Exception
     */
    private function findByIds(array $ids, array $willReturn): array
    {
        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('select')
            ->with('id', 'name', 'code')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('from')
            ->with('countries')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('where')
            ->with('id IN (:ids)')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('ids', $ids, ArrayParameterType::STRING)
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($this->result);

        $this->result
            ->expects(self::once())
            ->method('fetchAllAssociative')
            ->willReturn($willReturn);

        return $this->countryReader->findByIDs($ids);
    }

    /**
     * @throws Exception
     */
    private function findAll(array $willReturn): array
    {
        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('select')
            ->with('id', 'name', 'code')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('from')
            ->with('countries')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('name')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('addOrderBy')
            ->with('id')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($this->result);

        $this->result
            ->expects(self::once())
            ->method('fetchAllAssociative')
            ->willReturn($willReturn);

        return $this->countryReader->findAll();
    }
}
