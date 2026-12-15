<?php

declare(strict_types=1);

namespace App\MessageHandler;
use App\Repository\DocumentRepository;
use App\Enum\DocumentStatus;
use App\Message\ProcessDocument;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use App\Service\PdfTextExtractor;

#[AsMessageHandler]
final class ProcessDocumentHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly DocumentRepository $documentRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly PdfTextExtractor $pdfTextExtractor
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

        $filePath = '/var/www/storage/documents/' . $document->getUuid() . '.pdf';
        $text = $this->pdfTextExtractor->extract($filePath);
        $this->logger->info('PDF text extracted', [
            'uuid' => $document->getUuid(),
            'length' => mb_strlen($text),
        ]);

        $completed = $this->documentRepository->tryCompleteProcessing(
            $message->documentUuid,
            $token,
            $text
        );

        if (!$completed) {
            throw new \RuntimeException('Document processing could not be completed');
        }
        
        $this->logger->info('Document processing completed', [
            'uuid' => $message->documentUuid,
        ]);
    }
}