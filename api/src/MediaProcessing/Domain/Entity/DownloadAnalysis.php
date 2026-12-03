<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Entity;

use DateTimeImmutable;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisTransition;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadAnalysisStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\Shared\Domain\Aggregate\AggregateRoot;

final class DownloadAnalysis extends AggregateRoot
{
    private ?array $result = null;

    private ?string $error = null;

    private DownloadAnalysisStatus $status = DownloadAnalysisStatus::PENDING;

    private ?LeaseToken $leaseToken = null;

    private ?DateTimeImmutable $leaseExpiresAt = null;

    private ?DateTimeImmutable $startedAt = null;

    private ?DateTimeImmutable $completedAt = null;

    private ?DateTimeImmutable $failedAt = null;

    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        private readonly DownloadID $downloadId,
        private readonly DateTimeImmutable $createdAt
    ) {
    }

    public function applyStart(
        LeaseToken $leaseToken,
        DateTimeImmutable $leaseExpiresAt,
        DateTimeImmutable $changedAt,
        DownloadAnalysisStateMachineInterface $stateMachine
    ): void {
        $this->applyTransition(DownloadAnalysisTransition::START, $changedAt, $stateMachine);

        $this->leaseToken = $leaseToken;
        $this->leaseExpiresAt = $leaseExpiresAt;
        $this->startedAt = $changedAt;
    }

    public function applyComplete(
        array $result,
        DateTimeImmutable $changedAt,
        DownloadAnalysisStateMachineInterface $stateMachine
    ): void {
        $this->applyTransition(DownloadAnalysisTransition::COMPLETE, $changedAt, $stateMachine);

        $this->result = $result;
        $this->leaseToken = null;
        $this->leaseExpiresAt = null;
        $this->completedAt = $changedAt;
    }

    public function applyFail(
        string $error,
        DateTimeImmutable $changedAt,
        DownloadAnalysisStateMachineInterface $stateMachine
    ): void {
        $this->applyTransition(DownloadAnalysisTransition::FAIL, $changedAt, $stateMachine);

        $this->error = $error;
        $this->leaseToken = null;
        $this->leaseExpiresAt = null;
        $this->failedAt = $changedAt;
    }

    public function isPending(): bool
    {
        return $this->getStatus() === DownloadAnalysisStatus::PENDING;
    }

    public function isProcessing(): bool
    {
        return $this->getStatus() === DownloadAnalysisStatus::PROCESSING;
    }

    public function isCompleted(): bool
    {
        return $this->getStatus() === DownloadAnalysisStatus::COMPLETED;
    }

    public function getDownloadId(): DownloadID
    {
        return $this->downloadId;
    }

    public function getResult(): ?array
    {
        return $this->result;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStatus(): DownloadAnalysisStatus
    {
        return $this->status;
    }

    public function getLeaseToken(): ?LeaseToken
    {
        return $this->leaseToken;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLeaseExpiresAt(): ?DateTimeImmutable
    {
        return $this->leaseExpiresAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getFailedAt(): ?DateTimeImmutable
    {
        return $this->failedAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function applyTransition(
        DownloadAnalysisTransition $transition,
        DateTimeImmutable $changedAt,
        DownloadAnalysisStateMachineInterface $stateMachine
    ): void {
        $this->status = $stateMachine->apply($this, $transition);
        $this->updatedAt = $changedAt;
    }
}
