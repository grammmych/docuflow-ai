# DocuFlow AI

DocuFlow AI is a Symfony REST API for uploading PDFs and extracting text in the background. It reads embedded text first and falls back to OCR for scans. Users can track their own documents by UUID while a worker processes the files.

**Project status** — PDF extraction and OCR are implemented. AI analysis is planned. This is a backend engineering project with a local development setup.

## Architecture

```mermaid
flowchart TD
    Client["Client"] -->|HTTP| API["Nginx + Symfony API"]
    API -->|Save PDF| Files["Shared document storage"]
    API -->|Save metadata and owner| DB[("PostgreSQL")]
    API -->|Dispatch document UUID| Queue["RabbitMQ"]
    Queue --> Worker["Symfony Messenger worker"]
    Worker -->|Claim document| DB
    Files -->|Read PDF| Worker
    Worker --> Parser["Smalot PDF parser"]
    Parser --> Check{"Usable text?"}
    Check -->|Yes| Save["Save text and complete document"]
    Check -->|No| OCR["Poppler + Tesseract"]
    OCR --> Save
    Save --> DB
```

The diagram shows the successful processing path. A successful upload returns **HTTP 201** with a UUID. Text extraction runs separately, so the client can poll the document endpoint without keeping the upload request open.

### PDF processing

1. The API validates the uploaded PDF, stores it under its UUID in `storage/documents/` and associates it with the authenticated user.
2. The worker claims the document and reads the file from the shared volume. `PdfTextExtractor` uses `smalot/pdfparser` to read embedded text.
3. When the parser output is insufficient, `OcrTextExtractor` uses Poppler to count and render pages. Tesseract recognizes Ukrainian and English text. Symfony Process runs the external commands with timeouts.
4. The worker saves extracted text in `document_content` and marks the document as completed in one PostgreSQL transaction.

The normal status sequence is `uploaded` → `processing` → `completed`. The application also supports `failed`. A completed document can still contain OCR mistakes. Tables and mixed text/image PDFs deserve manual checks.

### Engineering decisions

- **Ownership checks.** Queries restrict the list to the signed-in user. A Symfony voter checks individual documents. Both a missing UUID and another user's document return HTTP 404.
- **Concurrent delivery.** PostgreSQL coordinates claims. A processing token identifies the active attempt so an older worker cannot overwrite a newer result after recovery.
- **Recovery.** A claim becomes eligible for recovery after 15 minutes. Messenger retries transient failures with backoff and has a separate failure transport. Recovering a stale claim and retrying a failed message are separate operations.
- **Worker lifecycle.** The worker supports graceful shutdown. Allow enough time for the current job to finish when stopping the container.

## Tech stack

| Layer | Components |
| --- | --- |
| HTTP and application | Nginx, PHP 8.4 FPM, Symfony 7.4 LTS |
| Authentication | Symfony Security, LexikJWTAuthenticationBundle |
| Persistence | PostgreSQL 17, Doctrine ORM and Migrations, UUID v7 |
| Background processing | Symfony Messenger, RabbitMQ, Monolog |
| Text extraction | Smalot/PdfParser, Symfony Process, Poppler, Tesseract OCR |
| Development | Docker Compose, Composer, Bruno |

## Local development

Install Git and Docker Engine with the Compose plugin or Docker Desktop. PHP, Composer and the OCR tools run inside the containers.

### 1. Clone and configure

```bash
git clone https://github.com/grammmych/docuflow-ai.git
cd docuflow-ai
mkdir -p storage/documents
```

Create `.env` next to `compose.yaml`. Replace both placeholders with distinct, URL-safe local passwords because Compose embeds them in connection URLs.

```dotenv
POSTGRES_PASSWORD=replace_with_local_database_password
RABBITMQ_PASSWORD=replace_with_local_broker_password
```

Symfony reads JWT settings from the application environment under `app/`. For a fresh setup, set a local passphrase in `app/.env.local` before generating keys. Keep any existing key pair and its matching passphrase together.

```dotenv
JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=replace_with_local_key_passphrase
```

Keep local secrets and private keys out of Git. Changing the root `.env` does not rotate credentials already initialized in persistent volumes.

### 2. Install dependencies and initialize the database

Start the application and its dependencies first so the worker has a complete installation when it starts.

```bash
docker compose up -d --build --wait postgres rabbitmq app
docker compose exec app composer install
docker compose exec app php bin/console lexik:jwt:generate-keypair --skip-if-exists
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console doctrine:schema:validate
docker compose up -d --build nginx worker
docker compose ps
```

The PHP-FPM process must be able to write to `./storage/documents` and the worker must be able to read it. Both containers mount it at `/var/www/storage/documents`.

### 3. Check the services

```bash
curl -fsS http://localhost:8080/api/health
```

```json
{"status":"ok","application":"DocuFlow AI"}
```

This checks the HTTP application. Verify the queue and worker with a PDF upload below. PostgreSQL listens on `127.0.0.1:5432`. The [RabbitMQ management UI](http://127.0.0.1:15672) uses the account `docuflow` and the configured broker password.

## REST API

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/api/health` | Public | Check the HTTP application |
| POST | `/api/auth/register` | Public | Register with email and password |
| POST | `/api/auth/login` | Public | Obtain a JWT |
| GET | `/api/users/me` | Bearer token | Get the current user |
| POST | `/api/documents` | Bearer token | Upload a PDF in the multipart field `file` |
| GET | `/api/documents` | Bearer token | List the current user's documents |
| GET | `/api/documents/{uuid}` | Bearer token | Read document metadata and processing status |

### Try an upload

Run these examples in the same shell. Use a new local test account for registration. If the account exists, go straight to login.

```bash
BASE_URL=http://localhost:8080/api
CREDENTIALS='{"email":"test@example.com","password":"ExamplePassword123!"}'

curl -i "$BASE_URL/auth/register" \
  -H 'Content-Type: application/json' -d "$CREDENTIALS"

curl -sS "$BASE_URL/auth/login" \
  -H 'Content-Type: application/json' -d "$CREDENTIALS"
```

Registration returns HTTP 201 on success, 422 for validation errors and 409 for a duplicate email. Copy the login response's `token` value below and point curl at a local PDF. The controller accepts a PDF up to 10 MiB. Nginx and PHP may enforce lower limits.

```bash
TOKEN='paste-token-here'
curl -i "$BASE_URL/documents" \
  -H "Authorization: Bearer $TOKEN" \
  -F 'file=@./sample.pdf;type=application/pdf'
```

Copy the returned `uuid` and repeat the first request to follow processing.

```bash
UUID='paste-document-uuid-here'
curl -sS "$BASE_URL/documents/$UUID" -H "Authorization: Bearer $TOKEN"
curl -sS "$BASE_URL/documents" -H "Authorization: Bearer $TOKEN"
```

## Verification and troubleshooting

Open `api-tests/DocuFlow AI/` in Bruno and select the `Local` environment. Use `http://localhost:8080` as the base URL.

| Manual check | Expected result |
| --- | --- |
| Upload a searchable PDF | Processing completes and the stored text contains a known phrase |
| Upload a multi-page scan | Recognized text contains distinctive words from each page in order |
| Request a document as another user | HTTP 404 |
| List documents without a token | HTTP 401 |

For extraction checks, inspect `document_content` locally. The status endpoint alone cannot establish text quality.

If processing stalls, inspect the worker logs and available application commands first.

```bash
docker compose logs --tail=100 worker
docker compose exec app php bin/console list app
docker compose exec app php bin/console app:recover-documents --help
```

After investigating the interruption, run `docker compose exec app php bin/console app:recover-documents` to redispatch stale processing jobs. For failed documents, inspect the cause and use the manual retry preparation command listed by the application before redispatching.

## Roadmap

- [x] JWT authentication, owner-scoped document access and PDF uploads
- [x] RabbitMQ processing, retries and stale job recovery
- [x] Hybrid PDF extraction and Ukrainian/English OCR
- [ ] PHPUnit unit, integration and API tests
- [ ] AI summarization, classification and structured extraction
- [ ] Incremental Clean Architecture and DDD refactoring with PHPStan
- [ ] React client
- [ ] OpenAPI documentation, CI and production hardening
