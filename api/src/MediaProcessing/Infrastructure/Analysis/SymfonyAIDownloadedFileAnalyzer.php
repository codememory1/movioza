<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Analysis;

use JsonException;
use Movioza\MediaProcessing\Application\Analysis\AnalyzedFile;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalysisResult;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalyzerInterface;
use Movioza\MediaProcessing\Application\Analysis\FileAnalysisDecision;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

final readonly class SymfonyAIDownloadedFileAnalyzer implements DownloadedFileAnalyzerInterface
{
    public function __construct(
        private AgentInterface $agent
    ) {
    }

    /**
     * @param array $paths
     *
     * @return DownloadedFileAnalysisResult
     * @throws ExceptionInterface
     * @throws JsonException
     * @throws \Symfony\AI\Agent\Exception\ExceptionInterface
     */
    public function analyze(array $paths): DownloadedFileAnalysisResult
    {
        $messages = new MessageBag(
            Message::ofUser(json_encode($paths, JSON_THROW_ON_ERROR))
        );

        $response = json_decode(
            $this->agent->call($messages)->asText(),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        return new DownloadedFileAnalysisResult(array_map(
            static fn (array $item): AnalyzedFile => new AnalyzedFile(
                $item['path'],
                $item['season_number'],
                $item['episode_numbers'],
                FileAnalysisDecision::from($item['decision']),
            ),
            $response
        ));
    }
}
