<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\DocumentRepository;
use App\Service\DocumentService;
use App\Security\Voter\DocumentVoter;
use App\Message\ProcessDocument;
use App\Service\DocumentStorage;
use App\Entity\User;
use App\Entity\Document;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Psr\Log\LoggerInterface;

final class DocumentController extends AbstractController
{
    #[Route('/api/documents', name: 'api_documents_create', methods: ['POST'])]
    public function create(
        Request $request,
        DocumentService $documentService,
        DocumentStorage $documentStorage,
        MessageBusInterface $messageBus,
        LoggerInterface $logger,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(
                ['error' => 'Unauthorized'],
                Response::HTTP_UNAUTHORIZED
            );
        }

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->json(
                ['error' => 'PDF file is required'],
                Response::HTTP_BAD_REQUEST
            );
        }

        if ($file->isValid() === false || $file->getMimeType() !== 'application/pdf' || $file->getSize() > (10 * 1024 * 1024)) {
            return $this->json(
                ['error' => 'Invalid PDF file'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $filename = $file->getClientOriginalName();

        if (
            !mb_check_encoding($filename, 'UTF-8')
            || trim($filename) === ''
            || mb_strlen($filename, 'UTF-8') > Document::MAX_FILENAME_LENGTH
        ) {
            return $this->json(
                ['error' => 'Invalid document filename'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $uuid = Uuid::v7();

        $documentStorage->store($file, $uuid);

        try {
            $document = $documentService->create(
                $filename,
                $user,
                $uuid
            );
        } catch (\Throwable $e) {
            try {
                $documentStorage->delete($uuid);
            } catch (\Throwable $cleanupException) {
                $logger->error('Failed to delete document after creation failure', [
                    'uuid' => $uuid->toRfc4122(),
                    'exception' => $cleanupException,
                ]);
            }

            throw $e;
        }

        $messageBus->dispatch(
            new ProcessDocument((string) $document->getUuid())
        );

        return $this->json(
            [
                'uuid' => $document->getUuid(),
                'filename' => $document->getFilename(),
                'status' => $document->getStatus()->value,
                'createdAt' => $document->getCreatedAt()?->setTimezone(new \DateTimeZone('Europe/Kyiv'))->format(\DateTimeInterface::ATOM),
            ],
            Response::HTTP_CREATED
        );
    }

    #[Route('/api/documents', name: 'api_documents_list', methods: ['GET'])]
    public function list(DocumentService $documentService): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(
                ['error' => 'Unauthorized'],
                Response::HTTP_UNAUTHORIZED
            );
        }

        $documents = $documentService->findByOwner($user);

        $result = [];

        foreach ($documents as $document) {
            $result[] = [
                'uuid' => $document->getUuid(),
                'filename' => $document->getFilename(),
                'status' => $document->getStatus()->value,
                'createdAt' => $document->getCreatedAt()?->setTimezone(new \DateTimeZone('Europe/Kyiv'))->format(\DateTimeInterface::ATOM),
            ];
        }

        return $this->json($result);
    }

    #[Route('/api/documents/{uuid}', name: 'api_documents_show', methods: ['GET'], format: 'json')]
    public function show(string $uuid, DocumentRepository $documentRepository): JsonResponse
    {
        $document = $documentRepository->findOneBy(['uuid' => $uuid]);

        if ($document === null) {
            return $this->json(
                ['error' => 'Document not found'],
                Response::HTTP_NOT_FOUND
            );
        }

        if (!$this->isGranted(DocumentVoter::VIEW, $document)) {
            return $this->json(
                ['error' => 'Document not found'],
                Response::HTTP_NOT_FOUND
            );
        }

        $result = [
            'uuid' => $document->getUuid(),
            'filename' => $document->getFilename(),
            'status' => $document->getStatus()->value,
            'createdAt' => $document->getCreatedAt()?->setTimezone(new \DateTimeZone('Europe/Kyiv'))->format(\DateTimeInterface::ATOM),
        ];

        return $this->json($result);
    }
}
