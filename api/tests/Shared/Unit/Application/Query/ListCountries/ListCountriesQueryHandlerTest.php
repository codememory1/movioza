<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Application\Query\ListCountries;

use Movioza\Shared\Application\Query\ListCountries\ListCountriesQuery;
use Movioza\Shared\Application\Query\ListCountries\ListCountriesHandler;
use Movioza\Shared\Application\Reader\CountryReaderInterface;
use Movioza\Shared\Application\ReadModel\CountryView;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListCountriesQueryHandlerTest extends TestCase
{
    #[Test]
    public function returnsCountriesFromReader(): void
    {
        $countries = [
            new CountryView(1, 'Georgia', 'GE'),
            new CountryView(2, 'Ukraine', 'UA'),
        ];
        $countryReader = $this->createMock(CountryReaderInterface::class);

        $countryReader
            ->expects(self::once())
            ->method('findAll')
            ->willReturn($countries);

        $handler = new ListCountriesHandler($countryReader);

        self::assertSame($countries, $handler(new ListCountriesQuery()));
    }
}
