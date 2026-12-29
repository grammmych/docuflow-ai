<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class DocumentStorage
{
    public function __construct(
        #[Autowire(param: 'app.documents_directory')]
        private readonly string $documentsDirectory,
    ) {}

    /**
     * Stores the uploaded file with a filename based on the given UUID.
     *
     * @param UploadedFile $file The uploaded file to store.
     * @param Uuid $uuid The UUID to use for the stored filename.
     */
    public function store(UploadedFile $file, Uuid $uuid): void
    {
        $file->move(
            $this->documentsDirectory,
            $this->getFilename($uuid)
        );
    }

    /**
     * Deletes the stored file corresponding to the given UUID.
     *
     * @param Uuid $uuid The UUID of the document to delete.
     *
     * @throws \RuntimeException If the file cannot be deleted.
     */
    public function delete(Uuid $uuid): void
    {
        $path = $this->getPath($uuid);

        if (!is_file($path)) {
            return;
        }

        if (!unlink($path)) {
            throw new \RuntimeException(
                sprintf('Cannot delete document file: %s', $path)
            );
        }
    }

    public function getPath(Uuid $uuid): string
    {
        return $this->documentsDirectory
            . DIRECTORY_SEPARATOR
            . $this->getFilename($uuid);
    }

    public function isReadable(Uuid $uuid): bool
    {
        $path = $this->getPath($uuid);

        return is_file($path) && is_readable($path);
    }

    private function getFilename(Uuid $uuid): string
    {
        return $uuid->toRfc4122() . '.pdf';
    }
}
