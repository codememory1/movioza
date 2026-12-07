<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StorageLocationTest extends TestCase
{
    /**
     * @return iterable<string, array{StorageKey, string, string}>
     */
    public static function invalidStorageLocations(): iterable
    {
        $key = StorageKey::DOWNLOADS_LOCAL;
        $emptyMessage = 'Storage path cannot be empty.';
        $tooLongMessage = 'Storage path cannot be longer than 255 characters.';
        $controlMessage = 'Storage path cannot contain control characters.';
        $segmentMessage = 'Storage path must not contain empty, "." or ".." segments.';

        yield 'empty string' => [$key, '', $emptyMessage];
        yield 'spaces' => [$key, '   ', $emptyMessage];
        yield 'tab only' => [$key, "\t", $emptyMessage];
        yield 'newline only' => [$key, "\n", $emptyMessage];
        yield 'carriage return only' => [$key, "\r", $emptyMessage];
        yield 'null byte only' => [$key, "\0", $emptyMessage];
        yield 'mixed whitespace' => [$key, " \t\r\n ", $emptyMessage];
        yield '256 ASCII characters' => [$key, str_repeat('a', 256), $tooLongMessage];
        yield '256 multibyte characters' => [$key, str_repeat('я', 256), $tooLongMessage];

        $embedded = [
            'tab' => "\t",
            'newline' => "\n",
            'carriage return' => "\r",
            'null byte' => "\0",
            'escape' => "\x1B",
            'delete' => "\x7F",
            'Unicode control' => "\u{0085}"
        ];

        foreach ($embedded as $name => $control) {
            yield "embedded $name" => [
                $key,
                "downloads/file$control.mkv",
                $controlMessage,
            ];
        }

        yield 'root slash' => [$key, '/', $segmentMessage];
        yield 'slashes only' => [$key, '///', $segmentMessage];
        yield 'absolute path' => [$key, '/downloads/file.mkv', $segmentMessage];
        yield 'current directory' => [$key, '.', $segmentMessage];
        yield 'parent directory' => [$key, '..', $segmentMessage];
        yield 'leading current directory' => [$key, './downloads', $segmentMessage];
        yield 'leading parent directory' => [$key, '../downloads', $segmentMessage];
        yield 'internal current directory' => [$key, 'downloads/./file.mkv', $segmentMessage];
        yield 'internal parent directory' => [$key, 'downloads/../file.mkv', $segmentMessage];
        yield 'trailing current directory' => [$key, 'downloads/.', $segmentMessage];
        yield 'trailing parent directory' => [$key, 'downloads/..', $segmentMessage];
        yield 'current directory before trailing slash' => [$key, 'downloads/./', $segmentMessage];
        yield 'parent directory before trailing slash' => [$key, 'downloads/../', $segmentMessage];
        yield 'empty internal segment' => [$key, 'downloads//file.mkv', $segmentMessage];
        yield 'multiple empty internal segments' => [$key, 'downloads///file.mkv', $segmentMessage];
    }

    /**
     * @return iterable<string, array{StorageKey, string}>
     */
    public static function validStorageLocations(): iterable
    {
        $key = StorageKey::DOWNLOADS_LOCAL;

        yield 'single character' => [$key, 'a'];
        yield 'directory' => [$key, 'downloads'];
        yield 'file name' => [$key, 'movie.mkv'];
        yield 'nested path' => [$key, 'downloads/movie/file.mkv'];
        yield 'trailing slash' => [$key, 'downloads/movie/'];
        yield 'UUID directory' => [$key, '0190b185-5d43-7d40-b3c8-9f6bdecedec4/'];
        yield 'hyphens and underscores' => [$key, 'downloads/my_movie-01.mkv'];
        yield 'spaces in names' => [$key, 'my downloads/movie file.mkv'];
        yield 'multibyte path' => [$key, 'загрузки/фильм.mkv'];
        yield 'hidden directory' => [$key, 'downloads/.cache/file.mkv'];
        yield 'three-dot segment' => [$key, 'downloads/.../file.mkv'];
        yield 'dots inside name' => [$key, 'downloads/movie..part.mkv'];
        yield '254 ASCII characters' => [$key, str_repeat('a', 254)];
        yield '255 ASCII characters' => [$key, str_repeat('a', 255)];
        yield '255 multibyte characters' => [$key, str_repeat('я', 255)];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidStorageLocations')]
    public function throwsExceptionOnInvalidStorageLocation(StorageKey $storageKey, string $path, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new StorageLocation($storageKey, $path);
    }

    #[Test]
    #[DataProvider(methodName: 'validStorageLocations')]
    public function createsWithValidStorageLocation(StorageKey $expectedStorageKey, string $expectedPath): void
    {
        $storageLocation = new StorageLocation($expectedStorageKey, $expectedPath);

        self::assertSame($expectedStorageKey, $storageLocation->getStorageKey());
        self::assertSame($expectedPath, $storageLocation->getStoragePath());
        self::assertSame([
            'storage_key' => $expectedStorageKey->value,
            'storage_path' => $expectedPath
        ], $storageLocation->getValue());
        self::assertSame("$expectedStorageKey->value:$expectedPath", (string) $storageLocation);
    }

    #[Test]
    public function equalsReturnTrueForSameStorageLocation(): void
    {
        $firstStorageLocation = new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'downloads/file.mkv');
        $secondStorageLocation = new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'downloads/file.mkv');

        self::assertTrue($firstStorageLocation->equals($secondStorageLocation));
    }

    #[Test]
    public function equalsReturnFalseForDifferentStorageLocation(): void
    {
        $firstStorageLocation = new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'downloads/file.mkv');
        $secondStorageLocation = new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'downloads/file2.mkv');

        self::assertFalse($firstStorageLocation->equals($secondStorageLocation));
    }
}
