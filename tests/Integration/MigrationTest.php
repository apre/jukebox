<?php

namespace Jukebox\Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Toujours sur des fichiers SQLite jetables, quelle que soit la base des autres tests. */
#[TestDox('Migrations')]
final class MigrationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/jukebox-migrations-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*'));
        rmdir($this->directory);
    }

    private function open(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->directory . '/base.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    #[TestDox('Une base vide reçoit toutes les migrations, une seule fois')]
    public function testFresh(): void
    {
        $pdo = $this->open();
        $expected = array_keys(migration_files('sqlite'));

        self::assertSame($expected, migrate_database($pdo));
        self::assertSame([], migrate_database($this->open()));
        self::assertSame($expected, array_keys(applied_migrations($pdo)));
    }

    #[TestDox('Une base d’avant les migrations est adoptée sans perdre de données')]
    public function testAdoption(): void
    {
        $pdo = $this->open();
        foreach (sql_statements(file_get_contents(migration_files('sqlite')['0001_initial'])) as $statement) {
            $pdo->exec($statement);
        }
        $pdo->exec("INSERT INTO users (email, password_hash, display_name) VALUES ('alice@example.com', 'x', 'Alice')");
        $pdo->exec("INSERT INTO sessions (fk_user, nom, hash) VALUES (1, 'Ma playlist', 'abc')");

        migrate_database($pdo);
        self::assertSame([['email' => 'alice@example.com', 'role' => 'user']], $pdo->query('SELECT email, role FROM users')->fetchAll());
        self::assertSame('Ma playlist', $pdo->query('SELECT nom FROM sessions')->fetchColumn());
    }

    #[TestDox('Une migration en échec annule tout le lot')]
    public function testRollback(): void
    {
        file_put_contents($this->directory . '/0001_ok.sqlite.sql', "CREATE TABLE un (id INTEGER);\n");
        file_put_contents($this->directory . '/0002_ko.sqlite.sql', "CREATE TABLE deux (id INTEGER);\nCREATE TABEL trois;\n");
        $pdo = $this->open();
        try {
            migrate_database($pdo, $this->directory);
            self::fail('La migration invalide aurait dû échouer.');
        } catch (\PDOException $exception) {
            self::assertFalse(table_exists($pdo, 'un'));
            self::assertFalse(table_exists($pdo, 'schema_migrations'));
        }

        file_put_contents($this->directory . '/0002_ko.sqlite.sql', "CREATE TABLE deux (id INTEGER);\n");
        self::assertSame(['0001_ok', '0002_ko'], migrate_database($pdo, $this->directory));
    }

    #[TestDox('Chaque migration existe pour SQLite et pour MariaDB')]
    public function testBothDrivers(): void
    {
        self::assertSame(array_keys(migration_files('sqlite')), array_keys(migration_files('mysql')));
    }

    #[TestDox('Le découpage ignore les commentaires et garde les points-virgules internes')]
    public function testStatements(): void
    {
        self::assertSame(
            ["INSERT INTO t VALUES ('a;b')", "CREATE TABLE u (\n  id INTEGER\n)"],
            sql_statements("-- un commentaire ; piégé\nINSERT INTO t VALUES ('a;b');\n\nCREATE TABLE u (\n  id INTEGER\n);\n")
        );
    }
}
