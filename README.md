# KhedmaHub

Symfony 6.4 JSON API for job offers, applications and recruiting conversations
(JWT authentication, candidate / company / admin roles).

## Running the tests

```bash
composer install
php bin/phpunit
```

That is all a clean checkout needs: no database server, no keys, no seed step.

- **Its own database.** In the `test` environment (`APP_ENV=test`, which `phpunit.dist.xml`
  forces), `.env.test` points `DATABASE_URL` at a SQLite file, `var/test/test.db`. The test
  bootstrap (`tests/bootstrap.php`) deletes that file and rebuilds the schema from the Doctrine
  mapping at the start of every run, and every test starts from empty tables, creating the
  users, profiles and offers it needs.
- **It never touches the dev database.** Before anything runs, the bootstrap checks that the
  environment is `test` and the database URL is exactly the SQLite one. If a `DATABASE_URL` is
  set in your shell (real environment variables win over `.env.test`), the suite refuses to run
  and says why. Unset it and try again.
- **Generated files.** A throwaway JWT keypair (`var/test/jwt`), uploaded files
  (`var/test/uploads`) and generated test images and PDFs (`var/test/fixtures`) all live under
  `var/test/`, which git ignores. The only committed binary fixtures are the EXIF orientation
  samples in `tests/Fixtures/exif-orientation` (MIT, see the README there).

Shortcuts:

| Command | What it does |
| --- | --- |
| `composer test` | Same as `php bin/phpunit`, without Composer's 300 s timeout. |
| `composer test:reset` | Rebuilds the test database and clears test uploads and generated fixtures by hand. You rarely need it, because each run starts clean anyway. |
| `php bin/phpunit tests/Functional/AuthTest.php` | Runs one area. |
| `php bin/phpunit --filter testApplyingTwiceIsRejected` | Runs one test. |
| `php bin/phpunit --group network` | Also checks the CDN scripts' integrity hashes against the files jsDelivr serves. This needs internet access, so it is left out by default. |

Requirements: PHP 8.2+ with the `pdo_sqlite`, `gd`, `exif`, `fileinfo`, `openssl` and `sodium`
extensions.

### What is covered

All tests are functional: real HTTP requests through the kernel (`WebTestCase`), with the
database checked afterwards. Each area covers the happy path and the refusals: no token, wrong
role, wrong owner, invalid input. A refused request must also leave the data unchanged.

| Class | Area |
| --- | --- |
| `AuthTest` | Registration (API and form), login and JWT, login throttling, registration rate limit |
| `JobOfferTest` | Public visibility (approved only), CRUD and ownership, edits reset approval, deletion rules, applying, approve and reject |
| `ApplicationTest` | Visibility per role, admin management, `candidateHasCv` |
| `NotificationTest` | Users read and mark only their own notifications, admin management |
| `ConversationMessageTest` | Company-initiated conversations with applicants only, no duplicates, participants-only replies |
| `SavedOfferTest` | Candidate self-service, approved offers only |
| `ProfileTest` | Candidate and company self-service editing, field whitelist, validation |
| `FileUploadTest` | Photo, logo and CV uploads: content-based type checks, size limits (2 MB images, 5 MB CV, 2000x2000 pixels), polyglots, re-encoding, EXIF orientation, download permissions |
| `SecurityTest` | SQL injection and XSS spot-checks, static guards on queries and templates, SRI |
| `CatalogTest` | Categories, skills, interviews |
| `IsolationTest` | The suite runs on its own SQLite database, with foreign keys enforced |
