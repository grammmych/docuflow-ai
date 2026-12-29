<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\DocumentRepository;
use App\Enum\DocumentStatus;
use App\Service\DocumentStorage;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'app:document:prepare-retry',
    description: 'Prepare a failed document for manual retry',
)]
final class DocumentPrepareRetryCommand
{
    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly DocumentStorage $documentStorage,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Document UUID')] string $uuid,
    ): int {
        if (!Uuid::isValid($uuid)) {
            $io->error('Invalid document UUID.');

            return Command::INVALID;
        }

        $document = $this->documentRepository->findOneBy([
            'uuid' => $uuid,
        ]);

        if ($document === null) {
            $io->error('Document not found.');

            return Command::FAILURE;
        }

        if ($document->getStatus() !== DocumentStatus::FAILED) {
            $io->warning(sprintf(
                'Document cannot be prepared for retry. Current status: %s',
                $document->getStatus()->value
            ));

            return Command::FAILURE;
        }

        if (!$this->documentStorage->isReadable($document->getUuid())) {
            $io->error('Document file is missing or not readable.');

            return Command::FAILURE;
        }

        $prepared = $this->documentRepository->tryPrepareForRetry(
            $document->getUuid()->toRfc4122()
        );

        if (!$prepared) {
            $io->warning(
                'Document could not be prepared for retry. Its state may have changed.'
            );

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Document %s prepared for retry.',
            $document->getUuid()->toRfc4122()
        ));

        $io->note(
            'Run messenger:failed:retry --transport=failed and select the matching document.'
        );

        return Command::SUCCESS;
    }
}