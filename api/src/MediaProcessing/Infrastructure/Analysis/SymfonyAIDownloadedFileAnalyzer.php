<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Analysis;

use JsonException;
use Movioza\MediaProcessing\Application\Analysis\AnalyzedFile;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalysisResult;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalyzerInterface;
use Movioza\MediaProcessing\Application\Analysis\FileAnalysisDecision;
use RuntimeException;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\OptionsResolver\OptionsResolver;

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
        $json = $this->agent->call($messages)->asText();

        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Invalid JSON response.', previous: $e);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid analysis response: expected a JSON array.');
        }

        $resolver = $this->createFileResponseResolver($paths);
        $analyzedFiles = [];

        foreach ($decoded as $item) {
            try {
                $item = $resolver->resolve($item);
            } catch (OptionsResolverException $e) {
                throw new RuntimeException('Invalid analysis response.', previous: $e);
            }

            $analyzedFiles[] = new AnalyzedFile(
                $item['path'],
                $item['season_number'],
                $item['episode_numbers'],
                FileAnalysisDecision::from($item['decision']),
            );
        }

        return new DownloadedFileAnalysisResult($analyzedFiles);
    }

    /**
     * Configures validation for one analysis entry.
     *
     * @param list<string> $paths
     */
    private function createFileResponseResolver(array $paths): OptionsResolver
    {
        $resolver = new OptionsResolver();

        $resolver->setRequired([
            'path',
            'season_number',
            'episode_numbers',
            'decision'
        ]);

        $resolver->setAllowedTypes('path', ['string']);
        $resolver->setAllowedValues('path', $paths);

        $resolver->setAllowedTypes('season_number', ['int', 'null']);

        $resolver->setAllowedTypes('episode_numbers', 'int[]');
        $resolver->setAllowedValues(
            'episode_numbers',
            static fn (array $numbers): bool => array_is_list($numbers)
        );

        $resolver->setAllowedTypes('decision', 'string');
        $resolver->setAllowedValues(
            'decision',
            array_column(FileAnalysisDecision::cases(), 'value')
        );

        return $resolver;
    }
}
