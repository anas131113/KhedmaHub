<?php

use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

$projectDir = dirname(__DIR__);

// ---------------------------------------------------------------------------------------------
// Isolation guard: the suite deletes every row of every table before each test, so it must
// never run against anything but its own SQLite file (see .env.test). A DATABASE_URL set in the
// real environment would win over .env.test, so this is checked rather than assumed.
// ---------------------------------------------------------------------------------------------
$databaseUrl = (string) ($_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? '');
$expectedUrl = 'sqlite:///%kernel.project_dir%/var/test/test.db';

if ('test' !== ($_SERVER['APP_ENV'] ?? null) || $databaseUrl !== $expectedUrl) {
    fwrite(\STDERR, sprintf(
        "\nRefusing to run the test suite: it must use APP_ENV=test and DATABASE_URL=\"%s\" (from .env.test).\n".
        "Found APP_ENV=\"%s\" and DATABASE_URL=\"%s\". Unset DATABASE_URL in your shell environment and try again.\n\n",
        $expectedUrl,
        $_SERVER['APP_ENV'] ?? '',
        $databaseUrl,
    ));
    exit(1);
}

// ---------------------------------------------------------------------------------------------
// Test-only JWT keypair, generated once into var/test/jwt (never committed).
// ---------------------------------------------------------------------------------------------
$jwtDir = $projectDir.'/var/test/jwt';
if (!is_file($jwtDir.'/private.pem') || !is_file($jwtDir.'/public.pem')) {
    if (!is_dir($jwtDir)) {
        mkdir($jwtDir, 0700, true);
    }

    // An explicit minimal OpenSSL config: PHP on Windows often has no openssl.cnf to fall back on.
    $openSslConfig = $jwtDir.'/openssl.cnf';
    file_put_contents($openSslConfig, "[req]\ndistinguished_name = dn\n[dn]\n");
    $options = ['config' => $openSslConfig, 'private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA];

    $key = openssl_pkey_new($options);
    if (false === $key || !openssl_pkey_export($key, $privatePem, $_SERVER['JWT_PASSPHRASE'], $options)) {
        fwrite(\STDERR, "\nCould not generate the test JWT keypair: ".openssl_error_string()."\n\n");
        exit(1);
    }

    file_put_contents($jwtDir.'/private.pem', $privatePem);
    file_put_contents($jwtDir.'/public.pem', openssl_pkey_get_details($key)['key']);
}

// ---------------------------------------------------------------------------------------------
// Fresh schema for every run, built from the entity mapping (the migrations are MySQL SQL).
// Each test then starts from empty tables: see App\Tests\Support\ApiTestCase::setUp().
// ---------------------------------------------------------------------------------------------
if (!is_dir($projectDir.'/var/test')) {
    mkdir($projectDir.'/var/test', 0777, true);
}
@unlink($projectDir.'/var/test/test.db');

$kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();

$entityManager = $kernel->getContainer()->get('doctrine')->getManager();
assert($entityManager instanceof EntityManagerInterface);

$connectionParams = $entityManager->getConnection()->getParams();
if (!str_ends_with(str_replace('\\', '/', (string) ($connectionParams['path'] ?? '')), '/var/test/test.db')) {
    fwrite(\STDERR, "\nRefusing to run the test suite: the test kernel is not connected to var/test/test.db.\n\n");
    exit(1);
}

(new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
$kernel->shutdown();
unset($kernel, $entityManager);

// ---------------------------------------------------------------------------------------------
// `composer test:reset` runs this file directly: also clear stored uploads and the generated
// file fixtures, then report. (PHPUnit itself only needs the fresh schema above.)
// ---------------------------------------------------------------------------------------------
if (in_array('--reset', $_SERVER['argv'] ?? [], true) && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $filesystem = new Symfony\Component\Filesystem\Filesystem();
    $filesystem->remove([$projectDir.'/var/test/uploads', $projectDir.'/var/test/fixtures']);

    echo "Test database recreated: var/test/test.db (SQLite, empty schema).\n";
    echo "Uploads and generated fixtures cleared. The dev database was not touched.\n";
}
