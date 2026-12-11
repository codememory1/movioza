<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Domain\Entity;

use DateTimeImmutable;
use Faker\Factory;
use Movioza\People\Domain\Entity\Person;
use Movioza\People\Domain\Enum\PersonGender;
use Movioza\People\Domain\Enum\PersonImageType;
use Movioza\People\Domain\ValueObject\ImageID;
use Movioza\People\Domain\ValueObject\PersonID;
use Movioza\People\Domain\ValueObject\PersonName;
use Movioza\Shared\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonTest extends TestCase
{
    private DateTimeImmutable $createdAt;
    private string $biography;
    private Person $person;

    protected function setUp(): void
    {
        parent::setUp();

        $faker = Factory::create();

        $this->createdAt = new DateTimeImmutable('2026-12-01T10:00:00+00:00');
        $this->biography = $faker->realText();
        $this->person = new Person(
            new PersonID(1),
            new PersonName('Alex'),
            new Slug('alex'),
            $this->biography,
            PersonGender::MALE,
            new DateTimeImmutable('1986-12-01T10:00:00+00:00'),
            $this->createdAt
        );
    }

    #[Test]
    public function createsWithInitialState(): void
    {
        self::assertSame(1, $this->person->getId()->getValue());
        self::assertSame('Alex', $this->person->getName()->getValue());
        self::assertSame('alex', $this->person->getSlug()->getValue());
        self::assertSame($this->biography, $this->person->getBiography());
        self::assertSame(PersonGender::MALE, $this->person->getGender());
        self::assertEquals($this->createdAt, $this->person->getCreatedAt());
        self::assertCount(0, $this->person->getImages());
        self::assertNull($this->person->getUpdatedAt());
    }

    #[Test]
    public function assignImageAndChangeTime(): void
    {
        $changedAt = new DateTimeImmutable('2026-12-02T10:00:00+00:00');

        self::assertTrue($this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            $changedAt
        ));
        self::assertSame(1, $this->person->getId()->getValue());
        self::assertSame('Alex', $this->person->getName()->getValue());
        self::assertSame('alex', $this->person->getSlug()->getValue());
        self::assertSame($this->biography, $this->person->getBiography());
        self::assertSame(PersonGender::MALE, $this->person->getGender());
        self::assertEquals($this->createdAt, $this->person->getCreatedAt());
        self::assertCount(1, $this->person->getImages());
        self::assertEquals($changedAt, $this->person->getUpdatedAt());

        $photo = $this->person->getImages()[0];

        self::assertSame(PersonImageType::PHOTO, $photo->getType());
        self::assertSame('01a24afa-29ab-7618-811e-462c3f29e300', $photo->getImageId()->getValue());
        self::assertEquals($changedAt, $photo->getCreatedAt());
    }

    #[Test]
    public function assignImageDoesNotReplaceAlreadyAddedImage(): void
    {
        $firstChangedAt = new DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $secondChangedAt = new DateTimeImmutable('2026-12-03T10:00:00+00:00');

        self::assertTrue($this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            $firstChangedAt
        ));
        self::assertTrue($this->person->assignImage(
            new ImageID('01a24b21-f25d-75be-877d-9b4e33002838'),
            PersonImageType::PHOTO,
            $secondChangedAt
        ));
        self::assertCount(2, $this->person->getImages());

        $firstPhoto = $this->person->getImages()[0];
        $secondPhoto = $this->person->getImages()[1];

        self::assertSame(PersonImageType::PHOTO, $firstPhoto->getType());
        self::assertSame('01a24afa-29ab-7618-811e-462c3f29e300', $firstPhoto->getImageId()->getValue());
        self::assertEquals($firstChangedAt, $firstPhoto->getCreatedAt());

        self::assertSame(PersonImageType::PHOTO, $secondPhoto->getType());
        self::assertSame('01a24b21-f25d-75be-877d-9b4e33002838', $secondPhoto->getImageId()->getValue());
        self::assertEquals($secondChangedAt, $secondPhoto->getCreatedAt());
    }

    #[Test]
    public function unassignImageReturnTrue(): void
    {
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );

        $unassignedAt = new DateTimeImmutable('2026-12-03T10:00:00+00:00');

        self::assertTrue($this->person->unassignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            $unassignedAt
        ));
        self::assertCount(0, $this->person->getImages());
        self::assertEquals($unassignedAt, $this->person->getUpdatedAt());
    }

    #[Test]
    public function unassignImageReturnTrueIfMultipleImages(): void
    {
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e301'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );

        $unassignedAt = new DateTimeImmutable('2026-12-03T10:00:00+00:00');

        self::assertTrue($this->person->unassignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e301'),
            PersonImageType::PHOTO,
            $unassignedAt
        ));
        self::assertCount(1, $this->person->getImages());

        $remainingImage = $this->person->getImages()[0];

        self::assertSame('01a24afa-29ab-7618-811e-462c3f29e300', $remainingImage->getImageId()->getValue());
    }

    #[Test]
    public function hasImageReturnTrueIfExists(): void
    {
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e301'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );

        self::assertTrue($this->person->hasImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO
        ));
        self::assertTrue($this->person->hasImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e301'),
            PersonImageType::PHOTO
        ));
    }

    #[Test]
    public function hasImageReturnFalseIfNotExists(): void
    {
        self::assertFalse($this->person->hasImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO
        ));

        // If there are any images
        $this->person->assignImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e300'),
            PersonImageType::PHOTO,
            new DateTimeImmutable('2026-12-02T10:00:00+00:00')
        );

        self::assertFalse($this->person->hasImage(
            new ImageID('01a24afa-29ab-7618-811e-462c3f29e301'),
            PersonImageType::PHOTO
        ));
    }
}
