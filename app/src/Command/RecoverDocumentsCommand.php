<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use App\Repository\DocumentRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Message\ProcessDocument;

#[AsCommand(
    name: 'app:recover-documents',
    description: 'Redispatch documents with expired processing time',
)]
final class RecoverDocumentsCommand {
    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly MessageBusInterface $messageBus
    )
    {}

    public function __invoke(
        OutputInterface $output
    ): int {
        $documents = $this->documentRepository->findStuckDocuments();
        foreach ($documents as $uuid) {
            $this->messageBus->dispatch(new ProcessDocument($uuid));
        }
        $count = count($documents);
        $output->writeln(sprintf('Dispatched document processing message for %d documents.', $count));

        return Command::SUCCESS;
    }
}
