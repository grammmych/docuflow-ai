<?php

declare(strict_types=1);

namespace App\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use App\Repository\DocumentRepository;
use App\Enum\DocumentStatus;
use App\Message\ProcessDocument;
use App\Contract\TextExtractorInterface;
use App\Exception\DocumentProcessingException;
use App\Service\DocumentStorage;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;

#[AsMessageHandler]
final class ProcessDocumentHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly DocumentRepository $documentRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TextExtractorInterface $textExtractor,
        private readonly DocumentStorage $documentStorage,
    ) {}

    /**
     * Handle the incoming message.
     *
     * @param ProcessDocument $message
     */
    public function __invoke(ProcessDocument $message): void
    {
        $document = $this->documentRepository->findOneBy(['uuid' => $message->documentUuid]);
        if ($document === null) {
            $this->logger->warning('Document not found', [
                'uuid' => $message->documentUuid,
            ]);
            return;
        }

        if ($document->getStatus() === DocumentStatus::COMPLETED) {
            $this->logger->info('Document already processed, skipping', [
                'uuid' => $message->documentUuid,
            ]);

            return;
        }

        $token = $this->documentRepository->tryStartProcessing(
            $message->documentUuid
        );

        if ($token === null) {
            $this->entityManager->refresh($document);

            if ($document->getStatus() === DocumentStatus::COMPLETED) {
                $this->logger->info('Document already processed, skipping', [
                    'uuid' => $message->documentUuid,
                ]);
                return;
            }

            if ($document->getStatus() === DocumentStatus::PROCESSING) {
                $this->logger->info('Document is already in processing state', [
                    'uuid' => $message->documentUuid,
                    'processingStartedAt' => $document->getProcessingStartedAt()?->format(\DateTimeInterface::ATOM),
                ]);
                return;
            }

            $this->logger->warning('Document was not claimed for processing', [
                'uuid' => $message->documentUuid,
                'status' => $document->getStatus()->value,
            ]);
            return;
        }

        $this->logger->info('Document processing started', [
            'uuid' => $message->documentUuid,
            'tokenFingerprint' => substr(
                hash('sha256', $token->toRfc4122()),
                0,
                12
            ),
        ]);

        try {
            $filePath = $this->documentStorage->getPath(
                $document->getUuid()
            );

            $text = $this->textExtractor->extract($filePath);

            $this->logger->info('Document text extracted', [
                'uuid' => $message->documentUuid,
                'extractor' => $this->textExtractor::class,
                'length' => mb_strlen($text),
            ]);

            $completed = $this->documentRepository->tryCompleteProcessing(
                $message->documentUuid,
                $token,
                $text
            );
        } catch (\Throwable $e) {
            try {
                $released = $this->documentRepository->tryReleaseProcessing(
                    $message->documentUuid,
                    $token
                );

                $this->logger->error('Document processing failed', [
                    'uuid' => $message->documentUuid,
                    'released' => $released,
                    'exception' => $e,
                ]);
            } catch (\Throwable $releaseException) {
                $this->logger->error('Failed to release document processing', [
                    'uuid' => $message->documentUuid,
                    'exception' => $releaseException,
                ]);
            }

            throw new DocumentProcessingException(
                processingToken: $token,
                previous: $e
            );
        }

        if (!$completed) {
            $this->logger->warning('Document processing ownership lost', [
                'uuid' => $message->documentUuid,
            ]);

            return;
        }

        $this->logger->info('Document processing completed', [
            'uuid' => $message->documentUuid,
        ]);
    }
}
