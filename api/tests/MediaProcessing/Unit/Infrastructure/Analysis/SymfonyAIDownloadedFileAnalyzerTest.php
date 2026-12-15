<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Analysis;

use Generator;
use Movioza\MediaProcessing\Application\Analysis\AnalyzedFile;
use Movioza\MediaProcessing\Application\Analysis\FileAnalysisDecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\AI\Agent\Execution\Update\Result;
use JsonException;
use Movioza\MediaProcessing\Infrastructure\Analysis\SymfonyAIDownloadedFileAnalyzer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\TextResult;

final class SymfonyAIDownloadedFileAnalyzerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, mixed, mixed, mixed}>
     */
    public static function invalidAnalysisValues(): iterable
    {
        // path
        yield 'path is null' => [null, 1, [1], 'matched'];
        yield 'path is empty' => ['', 1, [1], 'matched'];
        yield 'path is whitespace' => ['   ', 1, [1], 'matched'];
        yield 'path is not in input' => ['/other', 1, [1], 'matched'];
        yield 'path is an integer' => [1, 1, [1], 'matched'];
        yield 'path is a float' => [1.5, 1, [1], 'matched'];
        yield 'path is true' => [true, 1, [1], 'matched'];
        yield 'path is false' => [false, 1, [1], 'matched'];
        yield 'path is an array' => [[], 1, [1], 'matched'];
        yield 'path is an object' => [['path' => '/test'], 1, [1], 'matched'];

        // season_number
        yield 'season is a numeric string' => ['/test', '1', [1], 'matched'];
        yield 'season is an empty string' => ['/test', '', [1], 'matched'];
        yield 'season is an integral float' => ['/test', 1.0, [1], 'matched'];
        yield 'season is a fractional float' => ['/test', 1.5, [1], 'matched'];
        yield 'season is true' => ['/test', true, [1], 'matched'];
        yield 'season is false' => ['/test', false, [1], 'matched'];
        yield 'season is an array' => ['/test', [], [1], 'matched'];
        yield 'season is an object' => ['/test', ['number' => 1], [1], 'matched'];

        // episode_numbers
        yield 'episodes are null' => ['/test', 1, null, 'matched'];
        yield 'episodes are an integer' => ['/test', 1, 1, 'matched'];
        yield 'episodes are a string' => ['/test', 1, '1', 'matched'];
        yield 'episodes are true' => ['/test', 1, true, 'matched'];
        yield 'episodes are false' => ['/test', 1, false, 'matched'];
        yield 'episode is a numeric string' => ['/test', 1, ['1'], 'matched'];
        yield 'episode types are mixed' => ['/test', 1, [1, '2'], 'matched'];
        yield 'episode is an integral float' => ['/test', 1, [1.0], 'matched'];
        yield 'episode is a fractional float' => ['/test', 1, [1.5], 'matched'];
        yield 'episode is null' => ['/test', 1, [null], 'matched'];
        yield 'episode is an array' => ['/test', 1, [[1]], 'matched'];
        yield 'episode indexes do not start at zero' => ['/test', 1, [1 => 1], 'matched'];
        yield 'episodes have string keys' => ['/test', 1, ['first' => 1], 'matched'];

        // decision
        yield 'decision is null' => ['/test', 1, [1], null];
        yield 'decision is empty' => ['/test', 1, [1], ''];
        yield 'decision is whitespace' => ['/test', 1, [1], '   '];
        yield 'decision is unknown' => ['/test', 1, [1], 'unknown'];
        yield 'decision has incorrect case' => ['/test', 1, [1], 'MATCHED'];
        yield 'decision is an integer' => ['/test', 1, [1], 1];
        yield 'decision is a float' => ['/test', 1, [1], 1.5];
        yield 'decision is true' => ['/test', 1, [1], true];
        yield 'decision is false' => ['/test', 1, [1], false];
        yield 'decision is an array' => ['/test', 1, [1], []];
        yield 'decision is an object' => ['/test', 1, [1], ['value' => 'matched']];
    }

    /**
     * @throws ExceptionInterface
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     * @throws JsonException
     */
    #[Test]
    public function analyzeSendsCorrectMessages(): void
    {
        $paths = [
            '1/Example.Show.S01E01.1080p.WEB-DL.mkv',
            '1/Example.Show.S01E02.1080p.WEB-DL.mkv',
            '1/Example.Show.S01E03.1080p.WEB-DL.mkv',
            '1/Subtitles/Example.Show.S01E01.ru.srt',
            '1/Subtitles/Example.Show.S01E02.en.srt',
            '1/Sample/sample.mkv',
            '1/cover.jpg',
            '1/release.nfo',
        ];
        $expectedMessageContent = json_encode($paths, JSON_THROW_ON_ERROR);

        $agent = $this->createMock(AgentInterface::class);
        $execution = new Execution(static function (): Generator {
            yield new Result(new TextResult('[]'));
        });

        $agent
            ->expects(self::once())
            ->method('call')
            ->with(self::callback(static function (MessageBag $messages) use ($expectedMessageContent): bool {
                return count($messages) === 1
                    && $messages->getUserMessage()->asText() === $expectedMessageContent;
            }))
            ->willReturn($execution);

        new SymfonyAIDownloadedFileAnalyzer($agent)->analyze($paths);
    }

    /**
     * @throws ExceptionInterface
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     * @throws JsonException
     */
    #[Test]
    public function analyzeThrowsExceptionWhenInvalidJsonInResponse(): void
    {
        $agent = $this->createStub(AgentInterface::class);
        $execution = new Execution(static function (): Generator {
            yield new Result(new TextResult('invalid response'));
        });

        $agent
            ->method('call')
            ->willReturn($execution);

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage('Invalid JSON response.');

        new SymfonyAIDownloadedFileAnalyzer($agent)->analyze(['/test']);
    }

    /**
     * @throws ExceptionInterface
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     * @throws JsonException
     */
    #[Test]
    #[TestWith(data: ['path'])]
    #[TestWith(data: ['season_number'])]
    #[TestWith(data: ['episode_numbers'])]
    #[TestWith(data: ['decision'])]
    public function analyzeThrowsExceptionWhenMissingRequiredFieldsInResponse(string $expectedKey): void
    {
        $response = [
            [
                'path' => '1/Example.Show.S01E01.1080p.WEB-DL.mkv',
                'season_number' => 1,
                'episode_numbers' => [1],
                'decision' => 'matched'
            ],
            [
                'path' => '1/Example.Show.S01E02.1080p.WEB-DL.mkv',
                'season_number' => 1,
                'episode_numbers' => [2],
                'decision' => 'matched'
            ]
        ];

        unset($response[0][$expectedKey]);
        unset($response[1][$expectedKey]);

        $agent = $this->createStub(AgentInterface::class);
        $execution = new Execution(static function () use ($response): Generator {
            yield new Result(new TextResult(json_encode($response)));
        });

        $agent
            ->method('call')
            ->willReturn($execution);

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage('Invalid analysis response.');

        new SymfonyAIDownloadedFileAnalyzer($agent)->analyze(['/test']);
    }

    /**
     * @throws ExceptionInterface
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     * @throws JsonException
     */
    #[Test]
    #[DataProvider(methodName: 'invalidAnalysisValues')]
    public function analyzeThrowsExceptionWhenInvalidValue(mixed $path, mixed $seasonNumber, mixed $episodeNumbers, mixed $decision): void
    {
        $response = [
            [
                'path' => $path,
                'season_number' => $seasonNumber,
                'episode_numbers' => $episodeNumbers,
                'decision' => $decision
            ]
        ];

        $agent = $this->createStub(AgentInterface::class);
        $execution = new Execution(static function () use ($response): Generator {
            yield new Result(new TextResult(json_encode($response, flags: JSON_PRESERVE_ZERO_FRACTION)));
        });

        $agent
            ->method('call')
            ->willReturn($execution);

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage('Invalid analysis response.');

        new SymfonyAIDownloadedFileAnalyzer($agent)->analyze(['/test']);
    }

    /**
     * @throws ExceptionInterface
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     * @throws JsonException
     */
    #[Test]
    public function analyzeReturnValidResult(): void
    {
        $response = [
            [
                'path' => '1/Example.Show.S01E01.1080p.WEB-DL.mkv',
                'season_number' => 1,
                'episode_numbers' => [1],
                'decision' => 'matched'
            ],
            [
                'path' => '1/Example.Show.S01E02.1080p.WEB-DL.mkv',
                'season_number' => 1,
                'episode_numbers' => [2],
                'decision' => 'matched'
            ]
        ];

        $agent = $this->createStub(AgentInterface::class);
        $execution = new Execution(static function () use ($response): Generator {
            yield new Result(new TextResult(json_encode($response)));
        });

        $agent
            ->method('call')
            ->willReturn($execution);

        $result = new SymfonyAIDownloadedFileAnalyzer($agent)->analyze([
            '1/Example.Show.S01E01.1080p.WEB-DL.mkv',
            '1/Example.Show.S01E02.1080p.WEB-DL.mkv'
        ]);

        self::assertCount(2, $result->files);
        self::assertInstanceOf(AnalyzedFile::class, $result->files[0]);
        self::assertInstanceOf(AnalyzedFile::class, $result->files[1]);

        self::assertSame('1/Example.Show.S01E01.1080p.WEB-DL.mkv', $result->files[0]->path);
        self::assertSame(1, $result->files[0]->seasonNumber);
        self::assertSame([1], $result->files[0]->episodeNumbers);
        self::assertSame(FileAnalysisDecision::MATCHED, $result->files[0]->decision);

        self::assertSame('1/Example.Show.S01E02.1080p.WEB-DL.mkv', $result->files[1]->path);
        self::assertSame(1, $result->files[1]->seasonNumber);
        self::assertSame([2], $result->files[1]->episodeNumbers);
        self::assertSame(FileAnalysisDecision::MATCHED, $result->files[1]->decision);
    }
}
