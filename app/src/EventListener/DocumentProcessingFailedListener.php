<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Message\ProcessDocument;
use App\Exception\DocumentProcessingException;
use App\Repository\DocumentRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Throwable;

#[AsEventListener(
    event: WorkerMessageFailedEvent::class,
    priority: -50
)]
final class DocumentProcessingFailedListener
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly DocumentRepository $documentRepository,
    ) {}

    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();

        if (!$message instanceof ProcessDocument) {
            return;
        }

        if ($event->willRetry()) {
            return;
        }

        $exception = $this->findProcessingException(
            $event->getThrowable()
        );

        if ($exception === null) {
            $this->logger->warning('Processing exception not found', [
                'uuid' => $message->documentUuid,
                'exception' => $event->getThrowable(),
            ]);

            return;
        }

        try {
            $failed = $this->documentRepository->tryMarkAsFailed(
                $message->documentUuid,
                $exception->processingToken
            );
        } catch (Throwable $e) {
            $this->logger->critical('Failed to update document status', [
                'uuid' => $message->documentUuid,
                'exception' => $e,
            ]);

            return;
        }

        if (!$failed) {
            $this->logger->warning('Document failure transition rejected', [
                'uuid' => $message->documentUuid,
            ]);

            return;
        }

        $this->logger->error('Document marked as failed', [
            'uuid' => $message->documentUuid,
            'exception' => $exception->getPrevious(),
        ]);
    }

    private function findProcessingException(
        Throwable $exception
    ): ?DocumentProcessingException {
        do {
            if ($exception instanceof DocumentProcessingException) {
                return $exception;
            }

            $exception = $exception->getPrevious();
        } while ($exception !== null);

        return null;
    }
}