<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Document;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Enum\DocumentStatus;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Document>
 */
class DocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Document::class);
    }

    /**
     * Starts processing an uploaded document or reclaims an expired processing attempt.
     * @param string $uuid The UUID of the document to start processing for.
     * @return Uuid|null The processing token if the update was successful, or null otherwise.
     */
    public function tryStartProcessing(string $uuid):  ?Uuid
    {
        $conn = $this->getEntityManager()->getConnection();
        $sql = "
            UPDATE documents
            SET
                status = :processing,
                processing_started_at = (CURRENT_TIMESTAMP AT TIME ZONE 'UTC'),
                processing_token = :token
            WHERE uuid = :uuid
            AND (
                status = :uploaded
                OR (
                    status = :processing
                    AND processing_started_at < (
                        (CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
                        - INTERVAL '15 minutes'
                    )
                )
            )
        ";
        $token = Uuid::v4();
        $result = $conn->executeStatement($sql, [
            'uuid' => $uuid,
            'uploaded' => DocumentStatus::UPLOADED->value,
            'processing' => DocumentStatus::PROCESSING->value,
            'token' => $token->toRfc4122(),
        ]);

        return $result === 1 ? $token : null;
    }

    /**
     * Attempts to complete processing a document by updating its status to COMPLETED.
     * Returns true if the update was successful, or false if the document is not in the PROCESSING status
     * or the provided processing token does not match.
     * @param string $uuid The UUID of the document to complete processing for.
     * @param Uuid $token The processing token that must match the one stored for the document.
     * @return bool True if the document was successfully marked as COMPLETED, false otherwise.
     */
    public function tryCompleteProcessing(
        string $uuid,
        Uuid $token,
        string $text
    ): bool {
        $conn = $this->getEntityManager()->getConnection();
        $sql = "
            UPDATE documents
            SET
                status = :completed,
                processing_started_at = NULL,
                processing_token = NULL
            WHERE uuid = :uuid
                AND status = :processing
                AND processing_token = :token
        ";

        $conn->beginTransaction();
        try {
            $result = $conn->executeStatement($sql, [
                'uuid' => $uuid,
                'processing' => DocumentStatus::PROCESSING->value,
                'completed' => DocumentStatus::COMPLETED->value,
                'token' => $token->toRfc4122(),
            ]);
            if ($result !== 1) {
                $conn->rollBack();
                return false;
            }

            $contentSql = "
                INSERT INTO document_content (document_id, extracted_text)
                SELECT id, :text
                FROM documents
                WHERE uuid = :uuid
                ON CONFLICT (document_id)
                DO UPDATE SET extracted_text = EXCLUDED.extracted_text
            ";

            $conn->executeStatement($contentSql, [
                'uuid' => $uuid,
                'text' => $text,
            ]);

            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }

        return true;
    }

    public function tryReleaseProcessing(
        string $uuid,
        Uuid $token
    ): bool {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            UPDATE documents
            SET
                status = :uploaded,
                processing_started_at = NULL
            WHERE uuid = :uuid
                AND status = :processing
                AND processing_token = :token
        ";

        $result = $conn->executeStatement($sql, [
            'uuid' => $uuid,
            'uploaded' => DocumentStatus::UPLOADED->value,
            'processing' => DocumentStatus::PROCESSING->value,
            'token' => $token->toRfc4122(),
        ]);

        return $result === 1;
    }

    public function tryMarkAsFailed(
        string $uuid,
        Uuid $token
    ): bool {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            UPDATE documents
            SET
                status = :failed,
                processing_started_at = NULL,
                processing_token = NULL
            WHERE uuid = :uuid
                AND status = :uploaded
                AND processing_token = :token
        ";

        $result = $conn->executeStatement($sql, [
            'uuid' => $uuid,
            'uploaded' => DocumentStatus::UPLOADED->value,
            'failed' => DocumentStatus::FAILED->value,
            'token' => $token->toRfc4122(),
        ]);

        return $result === 1;
    }

    public function tryPrepareForRetry(string $uuid): bool
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            UPDATE documents
            SET
                status = :uploaded,
                processing_started_at = NULL,
                processing_token = NULL
            WHERE uuid = :uuid
                AND status = :failed
        ";

        $result = $conn->executeStatement($sql, [
            'uuid' => $uuid,
            'uploaded' => DocumentStatus::UPLOADED->value,
            'failed' => DocumentStatus::FAILED->value,
        ]);

        return $result === 1;
    }

    /**
     * @return string[] UUIDs of documents with expired processing time.
     */
    public function findStuckDocuments(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql =  "SELECT
            uuid
        FROM documents
        WHERE status = :status
        AND processing_started_at < (
            (CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
            - INTERVAL '15 minutes'
        )
        ORDER BY processing_started_at ASC
        LIMIT 100;";

        $result = $conn->executeQuery($sql, [
            'status' => DocumentStatus::PROCESSING->value,
        ]);

        return $result->fetchFirstColumn();
    }

//    /**
//     * @return Document[] Returns an array of Document objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('d')
//            ->andWhere('d.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('d.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Document
//    {
//        return $this->createQueryBuilder('d')
//            ->andWhere('d.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
