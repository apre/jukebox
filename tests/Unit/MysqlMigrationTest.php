<?php

namespace Jukebox\Tests\Unit;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Compatibilité des migrations MySQL')]
final class MysqlMigrationTest extends TestCase
{
    private function pdo(bool $columnExists): PDO
    {
        $columnQuery = $this->createMock(PDOStatement::class);
        $columnQuery->expects(self::once())->method('execute')->with(['users', 'role']);
        $columnQuery->method('fetchColumn')->willReturn($columnExists ? 1 : false);

        $insert = $this->createMock(PDOStatement::class);
        $insert->expects(self::once())->method('execute')->willReturn(true);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn('mysql');
        $pdo->method('prepare')->willReturnCallback(static function (string $query) use ($columnQuery, $insert): PDOStatement {
            if (strpos($query, 'SELECT 1 FROM information_schema.columns') === 0) {
                return $columnQuery;
            }
            if ($query === 'INSERT INTO schema_migrations (name, applied_at) VALUES (?, ?)') {
                return $insert;
            }
            self::fail('Requête inattendue : ' . $query);
        });
        return $pdo;
    }

    private function apply(PDO $pdo): void
    {
        $path = tempnam(sys_get_temp_dir(), 'jukebox-mysql-migration-');
        self::assertIsString($path);
        file_put_contents($path, "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `role` varchar(20) NOT NULL DEFAULT 'user';\n");
        try {
            apply_migration($pdo, '0002_user_role', $path);
        } finally {
            unlink($path);
        }
    }

    #[TestDox('MySQL ajoute une colonne absente sans la syntaxe IF NOT EXISTS')]
    public function testAddsMissingColumn(): void
    {
        $pdo = $this->pdo(false);
        $pdo->expects(self::once())->method('exec')->with("ALTER TABLE `users` ADD COLUMN `role` varchar(20) NOT NULL DEFAULT 'user'")->willReturn(0);
        $this->apply($pdo);
    }

    #[TestDox('MySQL enregistre la migration sans ajouter une colonne déjà présente')]
    public function testKeepsExistingColumn(): void
    {
        $pdo = $this->pdo(true);
        $pdo->expects(self::never())->method('exec');
        $this->apply($pdo);
    }
}
