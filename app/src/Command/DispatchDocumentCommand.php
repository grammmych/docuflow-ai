<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Message\ProcessDocument;
use Symfony\Component\Console\Attribute\Argument;

#[AsCommand(
    name: 'app:dispatch-document',
    description: 'Dispatch a test document processing message',
)]
final class DispatchDocumentCommand
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(
        #[Argument(
            name: 'uuid',
            description: 'The UUID of the document to process'
        )]
        string $uuid,
        OutputInterface $output
    ): int {
        $this->messageBus->dispatch(new ProcessDocument($uuid));
        $output->writeln('Dispatched document processing message.');

        return Command::SUCCESS;
    }
}