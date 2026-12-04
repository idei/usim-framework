<?php

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class InstallMigrationStatusChecker
{
    /**
     * @return array{exists:bool,issue:?string}
     */
    public function assessConnectivity(): array
    {
        return $this->assessDatabaseExistence();
    }

    /**
     * @return array{is_ready:bool,database_exists:bool,database_issue:?string,missing_tables:array<int,string>,missing_columns:array<string,array<int,string>>,missing_migrations:array<int,string>,notes:array<int,string>}
     */
    public function assess(): array
    {
        $repositories = config('usim.repositories', []);
        $drivers = is_array($repositories) ? $repositories : [];

        if (! PackageMigrationPathResolver::hasAnyEloquentDriver($drivers)) {
            return $this->buildAssessmentResult(true, true, null, [], [], []);
        }

        $databaseStatus = $this->assessDatabaseExistence();
        if ($databaseStatus['exists'] !== true) {
            $issue = (string) $databaseStatus['issue'];

            return $this->buildAssessmentResult(false, false, $issue, [], [], [$issue]);
        }

        [$requiredTables, $requiredColumns] = $this->resolveRequiredSchema($drivers);
        $missingTables = $this->detectMissingTables($requiredTables);
        $missingColumns = $this->detectMissingColumns($requiredColumns);
        $notes = Schema::hasTable('migrations')
            ? []
            : ['The migrations table does not exist; migration history cannot be verified.'];

        return $this->buildAssessmentResult(
            $missingTables === [] && $missingColumns === [],
            true,
            null,
            $missingTables,
            $missingColumns,
            $notes,
        );
    }

    /**
     * @param  array<int, string>  $missingTables
     * @param  array<string, array<int, string>>  $missingColumns
     * @param  array<int, string>  $notes
     * @return array{is_ready:bool,database_exists:bool,database_issue:?string,missing_tables:array<int,string>,missing_columns:array<string,array<int,string>>,missing_migrations:array<int,string>,notes:array<int,string>}
     */
    private function buildAssessmentResult(
        bool $isReady,
        bool $databaseExists,
        ?string $issue,
        array $missingTables,
        array $missingColumns,
        array $notes,
    ): array {
        return [
            'is_ready' => $isReady,
            'database_exists' => $databaseExists,
            'database_issue' => $issue,
            'missing_tables' => $missingTables,
            'missing_columns' => $missingColumns,
            'missing_migrations' => [],
            'notes' => $notes,
        ];
    }

    /**
     * @param  list<string>  $requiredTables
     * @return array<int, string>
     */
    private function detectMissingTables(array $requiredTables): array
    {
        $missing = [];
        foreach ($requiredTables as $table) {
            if (! Schema::hasTable($table)) {
                $missing[] = $table;
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, list<string>>  $requiredColumns
     * @return array<string, array<int, string>>
     */
    private function detectMissingColumns(array $requiredColumns): array
    {
        $missing = [];
        foreach ($requiredColumns as $table => $columns) {
            if (Schema::hasTable($table)) {
                $tableMissing = $this->missingColumnsForTable($table, $columns);
                if ($tableMissing !== []) {
                    $missing[$table] = $tableMissing;
                }
            }
        }

        return $missing;
    }

    /**
     * @param  list<string>  $columns
     * @return array<int, string>
     */
    private function missingColumnsForTable(string $table, array $columns): array
    {
        $missing = [];
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                $missing[] = $column;
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $drivers
     * @return array{0: list<string>, 1: array<string, list<string>>}
     */
    private function resolveRequiredSchema(array $drivers): array
    {
        $tables = [];
        $columns = [];

        if (PackageMigrationPathResolver::isEloquentDriver($drivers['users'] ?? 'eloquent')) {
            $tables[] = 'users';
            $columns['users'] = ['email', 'password'];
        }

        if (PackageMigrationPathResolver::isEloquentDriver($drivers['roles'] ?? 'eloquent')
            || PackageMigrationPathResolver::isEloquentDriver($drivers['permissions'] ?? 'eloquent')
        ) {
            $tables = [...$tables, 'roles', 'permissions', 'role_has_permissions', 'model_has_roles'];
            $columns['roles'] = ['name', 'guard_name'];
            $columns['permissions'] = ['name', 'guard_name'];
            $columns['role_has_permissions'] = ['role_id', 'permission_id'];
            $columns['model_has_roles'] = ['role_id', 'model_type', 'model_id'];
        }

        if (PackageMigrationPathResolver::isEloquentDriver($drivers['languages'] ?? 'eloquent')) {
            $tables[] = 'usim_languages';
            $columns['usim_languages'] = ['code', 'is_active', 'is_fallback'];
        }

        return [$tables, $columns];
    }

    /**
     * @return array{exists:bool,issue:?string}
     */
    private function assessDatabaseExistence(): array
    {
        $defaultConnection = config('database.default', 'mysql');
        if (! is_string($defaultConnection) || trim($defaultConnection) === '') {
            return [
                'exists' => false,
                'issue' => 'database.default is empty; cannot resolve database connection.',
            ];
        }

        $defaultConnection = trim($defaultConnection);
        $connectionConfig = config("database.connections.{$defaultConnection}");
        if (! is_array($connectionConfig)) {
            return [
                'exists' => false,
                'issue' => "Database connection [{$defaultConnection}] is not configured.",
            ];
        }

        $driver = is_string($connectionConfig['driver'] ?? null)
            ? strtolower(trim($connectionConfig['driver']))
            : '';

        return match ($driver) {
            'sqlite' => $this->assessSqliteDatabaseExistence($connectionConfig),
            'mysql', 'mariadb' => $this->assessServerDatabase($connectionConfig, $driver, null, 'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ? LIMIT 1'),
            'pgsql' => $this->assessPgsqlDatabaseExistence($connectionConfig),
            'sqlsrv' => $this->assessServerDatabase($connectionConfig, 'sqlsrv', 'master', 'SELECT 1 FROM sys.databases WHERE name = ?;'),
            default => $this->assessByConnectionProbe($defaultConnection, $driver),
        };
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return array{exists:bool,issue:?string}
     */
    private function assessSqliteDatabaseExistence(array $connectionConfig): array
    {
        $database = $this->extractDatabaseName($connectionConfig);
        if ($database === '') {
            return ['exists' => false, 'issue' => 'DB_DATABASE is empty for sqlite connection.'];
        }

        if ($database === ':memory:') {
            return ['exists' => true, 'issue' => null];
        }

        $databasePath = $this->isAbsolutePath($database) ? $database : base_path($database);

        return is_file($databasePath)
            ? ['exists' => true, 'issue' => null]
            : ['exists' => false, 'issue' => "SQLite database file does not exist: {$databasePath}"];
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || (bool) preg_match('/^[a-zA-Z]:[\\\\\/]/', $path);
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return array{exists:bool,issue:?string}
     */
    private function assessPgsqlDatabaseExistence(array $connectionConfig): array
    {
        $databaseName = $this->extractDatabaseName($connectionConfig);
        if ($databaseName === '') {
            return ['exists' => false, 'issue' => 'PGSQL DB_DATABASE is empty in configuration.'];
        }

        $sql = 'SELECT 1 FROM pg_database WHERE datname = ? LIMIT 1';
        try {
            return $this->runProbeSelect($connectionConfig, 'pgsql', 'postgres', $sql, $databaseName);
        } catch (QueryException) {
            return $this->assessServerDatabase($connectionConfig, 'pgsql', 'template1', $sql);
        } catch (Throwable $exception) {
            return ['exists' => false, 'issue' => "Unable to verify pgsql database existence: {$exception->getMessage()}"];
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return array{exists:bool,issue:?string}
     */
    private function assessServerDatabase(
        array $connectionConfig,
        string $driver,
        ?string $probeDatabase,
        string $sql,
    ): array {
        $databaseName = $this->extractDatabaseName($connectionConfig);
        if ($databaseName === '') {
            return ['exists' => false, 'issue' => strtoupper($driver).' DB_DATABASE is empty in configuration.'];
        }

        try {
            return $this->runProbeSelect($connectionConfig, $driver, $probeDatabase, $sql, $databaseName);
        } catch (Throwable $exception) {
            return ['exists' => false, 'issue' => "Unable to verify {$driver} database existence: {$exception->getMessage()}"];
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return array{exists:bool,issue:?string}
     */
    private function runProbeSelect(
        array $connectionConfig,
        string $driver,
        ?string $probeDatabase,
        string $sql,
        string $databaseName,
    ): array {
        $probe = 'usim_install_probe_'.$driver.'_'.substr(md5((string) microtime(true)), 0, 8);
        $probeConfig = $connectionConfig;
        $probeConfig['database'] = $probeDatabase;

        try {
            Config::set("database.connections.{$probe}", $probeConfig);
            DB::purge($probe);
            $result = DB::connection($probe)->selectOne($sql, [$databaseName]);

            return [
                'exists' => $result !== null,
                'issue' => $result !== null ? null : "Database [{$databaseName}] does not exist for {$driver}.",
            ];
        } finally {
            DB::disconnect($probe);
            DB::purge($probe);
            Config::set("database.connections.{$probe}", null);
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    private function extractDatabaseName(array $connectionConfig): string
    {
        return is_string($connectionConfig['database'] ?? null) ? trim($connectionConfig['database']) : '';
    }

    /**
     * @return array{exists:bool,issue:?string}
     */
    private function assessByConnectionProbe(string $connectionName, string $driver): array
    {
        try {
            DB::connection($connectionName)->select('SELECT 1');

            return ['exists' => true, 'issue' => null];
        } catch (Throwable $exception) {
            $label = $driver !== '' ? $driver : $connectionName;

            return [
                'exists' => false,
                'issue' => "Unable to connect using {$label} configuration: {$exception->getMessage()}",
            ];
        }
    }
}
