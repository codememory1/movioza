<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Workflow;

use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisTransition;
use Movioza\MediaProcessing\Domain\Exception\DownloadAnalysisTransitionNotAllowedException;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadAnalysisStateMachineInterface;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class SymfonyDownloadAnalysisWorkflow implements DownloadAnalysisStateMachineInterface
{
    public function __construct(
        private WorkflowInterface $stateMachine
    ) {
    }

    public function can(DownloadAnalysis $downloadAnalysis, DownloadAnalysisTransition $transition): bool
    {
        return $this->stateMachine->can($this->buildSubject($downloadAnalysis), $transition->value);
    }

    /**
     * Applies the transition to a temporary subject and returns the resulting domain status.
     *
     * @throws DownloadAnalysisTransitionNotAllowedException
     */
    public function apply(DownloadAnalysis $downloadAnalysis, DownloadAnalysisTransition $transition): DownloadAnalysisStatus
    {
        try {
            $marking = $this->stateMachine->apply($this->buildSubject($downloadAnalysis), $transition->value);

            // The configured state machine has one active place representing the resulting status.
            $status = array_key_first($marking->getPlaces());

            return DownloadAnalysisStatus::from($status);
        } catch (NotEnabledTransitionException $e) {
            throw new DownloadAnalysisTransitionNotAllowedException($downloadAnalysis->getStatus(), $transition, $e);
        }
    }

    private function buildSubject(DownloadAnalysis $downloadAnalysis): DownloadAnalysisWorkflowState
    {
        return new DownloadAnalysisWorkflowState($downloadAnalysis->getStatus());
    }
}
