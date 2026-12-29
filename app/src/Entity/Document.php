<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DocumentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Enum\DocumentStatus;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
#[ORM\Table(name: 'documents')]
class Document
{
    public const int MAX_FILENAME_LENGTH = 255;

    /**
     * Document constructor.
     *
     * @param Uuid|null $uuid
     */
    public function __construct(?Uuid $uuid = null)
    {
        $this->uuid = $uuid ?? Uuid::v7();
        $this->status = DocumentStatus::UPLOADED;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $uuid;

    #[ORM\Column(length: self::MAX_FILENAME_LENGTH)]
    private ?string $filename = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: false)]
    private ?User $owner = null;

    #[ORM\Column(type: 'string', length: 20, enumType: DocumentStatus::class)]
    private DocumentStatus $status;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processingStartedAt = null;

    #[ORM\Column(type: UuidType::NAME, nullable: true)]
    private ?Uuid $processingToken = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUuid(): Uuid
    {
        return $this->uuid;
    }

    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function setFilename(string $filename): static
    {
        $this->filename = $filename;

        return $this;
    }

    public function getStatus(): DocumentStatus
    {
        return $this->status;
    }

    public function setStatus(DocumentStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getProcessingStartedAt(): ?\DateTimeImmutable
    {
        return $this->processingStartedAt;
    }

    public function getProcessingToken(): ?Uuid
    {
        return $this->processingToken;
    }

    /**
     * Start processing the document.
     *
     * @throws \DomainException if the document cannot be processed in its current state
     */
    public function startProcessing(): void
    {
        // Дозволити перехід лише зі статусу UPLOADED.
        if ($this->getStatus() !== DocumentStatus::UPLOADED) {
            throw new \DomainException('Document cannot be processed in its current state');
        }

        // Встановити статус PROCESSING.
        $this->setStatus(DocumentStatus::PROCESSING);
    }

    /**
     * Complete the processing of the document.
     *
     * @throws \DomainException if the document cannot be completed in its current state
     */
    public function completeProcessing(): void
    {
        // Дозволити перехід лише зі статусу PROCESSING.
        if ($this->getStatus() !== DocumentStatus::PROCESSING) {
            throw new \DomainException('Document cannot be completed in its current state');
        }

        // Встановити статус COMPLETED.
        $this->setStatus(DocumentStatus::COMPLETED);
    }

    /**
     * Fail the processing of the document.
     *
     * @throws \DomainException if the document cannot be failed in its current state
     */
    public function failProcessing(): void
    {
        // Дозволити перехід лише зі статусу PROCESSING.
        if ($this->getStatus() !== DocumentStatus::PROCESSING) {
            throw new \DomainException('Document processing cannot be marked as failed in its current state');
        }

        // Встановити статус FAILED.
        $this->setStatus(DocumentStatus::FAILED);
    }
}
