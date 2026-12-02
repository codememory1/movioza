<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Command\AnalyzeDownload;

use DateInterval;
use InvalidArgumentException;
use Movioza\MediaProcessing\Application\Analysis\AnalyzedFile;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalysisResult;
use Movioza\MediaProcessing\Application\Analysis\DownloadedFileAnalyzerInterface;
use Movioza\MediaProcessing\Application\Exception\DownloadNotFoundException;
use Movioza\MediaProcessing\Application\Reader\DownloadFileReaderInterface;
use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\Repository\DownloadAnalysisRepositoryInterface;
use Movioza\MediaProcessing\Domain\Repository\DownloadRepositoryInterface;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadAnalysisStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\Shared\Application\Bus\Command\CommandHandlerInterface;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;
use Random\RandomException;
use Throwable;

final readonly class AnalyzeDownloadHandler implements CommandHandlerInterface
{
    public function __construct(
        private TransactionManagerInterface $tm,
        private DownloadRepositoryInterface $downloadRepository,
        private DownloadAnalysisRepositoryInterface $downloadAnalysisRepository,
        private DownloadFileReaderInterface $downloadFileReader,
        private DownloadedFileAnalyzerInterface $downloadedFileAnalyzer,
        private DownloadAnalysisStateMachineInterface $analysisStateMachine,
        private ClockInterface $clock,
        private int $leaseSeconds
    ) {
        if ($leaseSeconds <= 0) {
            throw new InvalidArgumentException('Analysis lease duration must be greater than zero.');
        }
    }

    /**
     * @throws RandomException
     * @throws Throwable
     */
    public function __invoke(AnalyzeDownloadCommand $command): void
    {
        $downloadId = $command->downloadId;
        $leaseToken = new LeaseToken(bin2hex(random_bytes(16)));

        if (!$this->claimDownloadAnalysis($downloadId, $leaseToken)) {
            return;
        }

        try {
            $paths = $this->downloadFileReader->findPathsByDownloadId($downloadId->getValue());

            if ($paths === null) {
                throw new DownloadNotFoundException($downloadId->getValue());
            }

            $analyzeResult = $this->downloadedFileAnalyzer->analyze($paths);
        } catch (Throwable $e) {
            $this->failAnalysis($downloadId, $leaseToken, $e->getMessage());

            throw $e;
        }

        $this->completeAnalysis($downloadId, $leaseToken, $analyzeResult);
    }

    private function claimDownloadAnalysis(DownloadID $downloadId, LeaseToken $leaseToken): bool
    {
        return $this->tm->transactional(function () use ($downloadId, $leaseToken) {
            // Lock the existing download to serialize analysis creation.
            $download = $this->downloadRepository->findByIdForUpdate($downloadId);

            if ($download === null) {
                throw new DownloadNotFoundException($downloadId->getValue());
            }

            if (!$download->isCompleted()) {
                return false;
            }

            $downloadAnalysis = $this->downloadAnalysisRepository->findByDownloadIdForUpdate($downloadId);
            $now = $this->clock->now();

            $downloadAnalysis ??= new DownloadAnalysis($downloadId, $now);

            if (!$downloadAnalysis->isPending()) {
                return false;
            }

            if ($downloadAnalysis->getLeaseExpiresAt() !== null && $downloadAnalysis->getLeaseExpiresAt() > $now) {
                return false;
            }

            $leaseExpiresAt = $now->add(new DateInterval(sprintf(
                'PT%dS',
                $this->leaseSeconds
            )));

            $downloadAnalysis->applyStart(
                $leaseToken,
                $leaseExpiresAt,
                $now,
                $this->analysisStateMachine
            );

            $this->downloadAnalysisRepository->save($downloadAnalysis);

            return true;
        });
    }

    private function completeAnalysis(DownloadID $downloadId, LeaseToken $leaseToken, DownloadedFileAnalysisResult $result): void
    {
        $this->tm->transactional(function () use ($downloadId, $leaseToken, $result) {
            $downloadAnalysis = $this->findClaimedAnalysisForUpdate($downloadId, $leaseToken);

            if ($downloadAnalysis === null) {
                return;
            }

            $downloadAnalysis->applyComplete(
                $this->serializeResult($result),
                $this->clock->now(),
                $this->analysisStateMachine
            );
        });
    }

    private function failAnalysis(DownloadID $downloadId, LeaseToken $leaseToken, string $error): void
    {
        $this->tm->transactional(function () use ($downloadId, $leaseToken, $error): void {
            $analysis = $this->findClaimedAnalysisForUpdate($downloadId, $leaseToken);

            if ($analysis === null) {
                return;
            }

            $analysis->applyFail(
                $error,
                $this->clock->now(),
                $this->analysisStateMachine
            );

            $this->downloadAnalysisRepository->save($analysis);
        });
    }

    /**
     * Must be called within an active transaction.
     *
     * Returns null when the analysis no longer belongs to this invocation.
     */
    private function findClaimedAnalysisForUpdate(DownloadID $downloadId, LeaseToken $leaseToken): ?DownloadAnalysis
    {
        $analysis = $this->downloadAnalysisRepository->findByDownloadIdForUpdate($downloadId);

        if ($analysis === null || !$analysis->isProcessing()) {
            return null;
        }

        if ($analysis->getLeaseToken()?->equals($leaseToken) !== true) {
            return null;
        }

        return $analysis;
    }

    /**
     * @return array{files: list<array<string, mixed>>}
     */
    private function serializeResult(DownloadedFileAnalysisResult $result): array
    {
        return [
            'files' => array_map(static fn (AnalyzedFile $file): array => [
                'path' => $file->path,
                'season_number' => $file->seasonNumber,
                'episode_numbers' => $file->episodeNumbers,
                'decision' => $file->decision->value,
            ], $result->files)
        ];
    }
}
