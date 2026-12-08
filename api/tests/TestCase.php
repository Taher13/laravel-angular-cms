<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class TestCase extends Illuminate\Foundation\Testing\TestCase
{
    /**
     * The base URL to use while testing the application.
     *
     * @var string
     */
    protected $baseUrl = 'http://localhost';

    /**
     * Fixed timestamp used for deterministic snapshot tests.
     *
     * @var string
     */
    const FIXED_NOW = '2026-01-15 12:00:00';

    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    /**
     * Configure deterministic test database and seed via existing seeders.
     */
    protected function setUpContractDatabase()
    {
        Carbon::setTestNow(Carbon::createFromFormat('Y-m-d H:i:s', self::FIXED_NOW, 'UTC'));

        Config::set('app.debug', false);
        Config::set('cache.default', 'array');
        Config::set('session.driver', 'array');

        $connection = env('DB_CONNECTION', 'mysql');
        Config::set('database.default', $connection);

        if ($connection === 'sqlite') {
            Config::set('database.connections.sqlite.database', ':memory:');
            DB::purge('sqlite');
            DB::reconnect('sqlite');
            Artisan::call('migrate');
        } else {
            $testDatabase = env('TEST_DB_DATABASE');
            if ($testDatabase) {
                Config::set("database.connections.{$connection}.database", $testDatabase);
            }
            $databaseName = (string) Config::get("database.connections.{$connection}.database", '');
            if (stripos($databaseName, 'test') === false && !env('ALLOW_DESTRUCTIVE_TEST_DB', false)) {
                throw new \RuntimeException(
                    "Refusing to wipe non-test database '{$databaseName}'. Set TEST_DB_DATABASE to a dedicated *_test database (or DB_CONNECTION=sqlite)."
                );
            }
            DB::purge($connection);
            DB::reconnect($connection);
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            $tables = DB::select('SHOW TABLES');
            foreach ($tables as $table) {
                $tableArray = (array) $table;
                $tableName = reset($tableArray);
                DB::statement('DROP TABLE IF EXISTS `' . $tableName . '`');
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            Artisan::call('migrate');
        }

        $this->seed('DatabaseSeeder');
    }

    /**
     * Issue an authenticated admin JWT via the same payload factory as AuthController@postLogin.
     *
     * @param int $userId
     * @return string
     */
    protected function issueAdminToken($userId = 1)
    {
        // Use tymon.jwt.manager directly so tymon.jwt.auth is not resolved against the
        // empty boot request before $this->call() binds the real HTTP request.
        $payload = app('tymon.jwt.payload.factory')->sub($userId)->aud('user')->make();
        return app('tymon.jwt.manager')->encode($payload)->get();
    }

    /**
     * Build server headers for an authenticated JSON API request.
     *
     * @param string $token
     * @return array
     */
    protected function authServer($token)
    {
        return [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'HTTP_ACCEPT'        => 'application/json',
        ];
    }

    /**
     * Record or compare a response snapshot (status code + full JSON body).
     *
     * Set UPDATE_SNAPSHOTS=1 in the environment to regenerate snapshot files.
     *
     * @param string   $name
     * @param int      $statusCode
     * @param mixed    $body       Decoded JSON array/value
     * @param callable $normalizer Optional normalizer for non-deterministic values (e.g. JWTs, random filenames)
     */
    protected function assertMatchesSnapshot($name, $statusCode, $body, $normalizer = null)
    {
        if (is_callable($normalizer)) {
            $body = $normalizer($body);
        }

        $snapshot = [
            'status_code' => (int) $statusCode,
            'body'        => $body,
        ];

        $dir = __DIR__ . '/snapshots';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = $dir . '/' . $name . '.json';
        $encoded = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

        if (getenv('UPDATE_SNAPSHOTS') === '1' || !file_exists($path)) {
            file_put_contents($path, $encoded);
            return;
        }

        $expected = file_get_contents($path);
        $this->assertSame(
            $expected,
            $encoded,
            "Response snapshot mismatch for '{$name}' (see {$path})."
        );
    }

    public function tearDown()
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
