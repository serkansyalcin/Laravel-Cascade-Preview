<?php

declare(strict_types=1);

namespace CascadePreview\Tests\MySql;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\RecordNotFound;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\MySql\ReadConnection;
use CascadePreview\MySqlCascadeAnalyzer;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

final class MySqlCascadeAnalyzerTest extends MySqlTestCase
{
    public function test_nested_cascade_counts_match_an_actual_delete_without_mutating_data(): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);

        $preview = (new MySqlCascadeAnalyzer($this->pdo, 'tenant'))->preview('users', 15);

        self::assertSame($before, $this->rowCounts(['users', 'orders', 'items']));
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame('tenant', $preview->connection);
        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(5, $preview->totalRelatedRows());

        // This delete belongs to the test oracle, never to the analyzer.
        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $after = $this->rowCounts(['users', 'orders', 'items']);
        $this->pdo->rollBack();

        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_overlapping_paths_are_deduplicated_before_descendants_are_counted(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY, root_id INT, FOREIGN KEY (root_id) REFERENCES roots(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE children (id INT PRIMARY KEY, root_id INT, parent_id INT, FOREIGN KEY (root_id) REFERENCES roots(id) ON DELETE CASCADE, FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE leaves (id INT PRIMARY KEY, child_id INT, FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO roots VALUES (1), (2)');
        $this->pdo->exec('INSERT INTO parents VALUES (1, 1), (2, 2)');
        $this->pdo->exec('INSERT INTO children VALUES (1, 1, 1), (2, 2, 1), (3, 2, 2)');
        $this->pdo->exec('INSERT INTO leaves VALUES (1, 1), (2, 2), (3, 3)');
        $before = $this->rowCounts(['roots', 'parents', 'children', 'leaves']);

        $preview = (new MySqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview('roots', 1);

        self::assertSame(2, $preview->rowsFor('children'));
        self::assertSame(2, $preview->rowsFor('leaves'));
        self::assertSame(6, $preview->totalAffectedRows());

        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM roots WHERE id = 1');
        $after = $this->rowCounts(['roots', 'parents', 'children', 'leaves']);
        $this->pdo->rollBack();

        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_it_follows_unique_referenced_columns_using_database_collation(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, code VARCHAR(20) UNIQUE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE orders (id INT PRIMARY KEY, user_code VARCHAR(20), FOREIGN KEY (user_code) REFERENCES users(code) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec("INSERT INTO users VALUES (15, 'Customer')");
        $this->pdo->exec("INSERT INTO orders VALUES (1, 'customer'), (2, NULL)");

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15);

        self::assertSame(1, $preview->rowsFor('orders'));
        self::assertSame(2, $preview->totalAffectedRows());
    }

    public function test_it_quotes_identifiers_and_uses_physical_table_prefixes(): void
    {
        $this->pdo->exec('CREATE TABLE `app_use``rs` (`key``id` VARCHAR(50) PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE `app_ord``ers` (`id` INT PRIMARY KEY, `user``key` VARCHAR(50), FOREIGN KEY (`user``key`) REFERENCES `app_use``rs`(`key``id`) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec("INSERT INTO `app_use``rs` VALUES ('0015')");
        $this->pdo->exec("INSERT INTO `app_ord``ers` VALUES (1, '0015')");

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('app_use`rs', '0015');

        self::assertSame('0015', $preview->rootKey);
        self::assertSame(1, $preview->rowsFor('app_ord`ers'));
        self::assertSame(2, $preview->totalAffectedRows());

        $before = $this->rowCounts(['app_use`rs', 'app_ord`ers']);
        $this->pdo->beginTransaction();
        $this->pdo->exec("DELETE FROM `app_use``rs` WHERE `key``id` = '0015'");
        $after = $this->rowCounts(['app_use`rs', 'app_ord`ers']);
        $this->pdo->rollBack();

        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_it_binds_record_keys_instead_of_interpolating_them(): void
    {
        $this->pdo->exec('CREATE TABLE users (id VARCHAR(100) PRIMARY KEY) ENGINE=InnoDB');
        $statement = $this->pdo->prepare('INSERT INTO users VALUES (?), (?)');
        $key = "15' OR 1=1 -- ";
        $statement->execute([$key, 'other']);

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', $key);

        self::assertSame(1, $preview->totalAffectedRows());
        self::assertSame($key, $preview->rootKey);
        self::assertSame(2, $this->rowCounts(['users'])['users']);
    }

    public function test_it_includes_soft_deleted_database_rows_and_ignores_non_cascade_actions(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE children (id INT PRIMARY KEY, user_id INT, deleted_at DATETIME NULL, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE nullable_children (id INT PRIMARY KEY, user_id INT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE blockers (id INT PRIMARY KEY, user_id INT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO users VALUES (1)');
        $this->pdo->exec("INSERT INTO children VALUES (1, 1, '2026-01-01 00:00:00')");
        $this->pdo->exec('INSERT INTO nullable_children VALUES (1, 1)');
        $this->pdo->exec('INSERT INTO blockers VALUES (1, 1)');

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 1);

        self::assertSame(1, $preview->rowsFor('children'));
        self::assertSame(0, $preview->rowsFor('nullable_children'));
        self::assertSame(0, $preview->rowsFor('blockers'));
        self::assertSame(2, $preview->totalAffectedRows());
    }

    public function test_it_counts_the_root_only_when_no_children_match(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('INSERT INTO users VALUES (17)');

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 17);

        self::assertSame(1, $preview->totalAffectedRows());
        self::assertSame(0, $preview->totalRelatedRows());
        self::assertCount(1, $preview->tables);
    }

    public function test_it_fails_when_the_selected_record_is_missing(): void
    {
        $this->createBasicCascade();
        $this->expectException(RecordNotFound::class);

        (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 99);
    }

    public function test_it_does_not_cache_counts_or_schema_between_previews(): void
    {
        $this->createBasicCascade();
        $analyzer = new MySqlCascadeAnalyzer($this->pdo);
        self::assertSame(6, $analyzer->preview('users', 15)->totalAffectedRows());
        $this->pdo->exec('CREATE TABLE notes (id INT PRIMARY KEY, user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO notes VALUES (1, 15)');
        $this->pdo->exec('INSERT INTO orders VALUES (4, 15)');

        self::assertSame(8, $analyzer->preview('users', 15)->totalAffectedRows());
    }

    public function test_it_preserves_the_callers_transaction_and_pdo_settings(): void
    {
        $this->createBasicCascade();
        $this->pdo->setAttribute(PDO::ATTR_CASE, PDO::CASE_UPPER);
        $this->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
        $settings = [];

        foreach ([PDO::ATTR_CASE, PDO::ATTR_STRINGIFY_FETCHES, PDO::ATTR_EMULATE_PREPARES] as $attribute) {
            $settings[$attribute] = $this->pdo->getAttribute($attribute);
        }

        $this->pdo->beginTransaction();
        $this->pdo->exec('INSERT INTO orders VALUES (4, 15)');

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15);

        self::assertSame(7, $preview->totalAffectedRows());
        self::assertTrue($this->pdo->inTransaction());
        foreach ($settings as $attribute => $value) {
            self::assertSame($value, $this->pdo->getAttribute($attribute));
        }
        $this->pdo->rollBack();
        self::assertSame(6, (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15)->totalAffectedRows());
    }

    #[DataProvider('analysisLimits')]
    public function test_limits_fail_explicitly_without_mutating_data(AnalysisLimits $limits): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);

        try {
            (new MySqlCascadeAnalyzer($this->pdo, limits: $limits))->preview('users', 15);
            self::fail('Expected the analysis limit to stop the preview.');
        } catch (AnalysisLimitExceeded) {
            self::assertSame($before, $this->rowCounts(['users', 'orders', 'items']));
        }
    }

    public static function analysisLimits(): iterable
    {
        yield 'rows' => [new AnalysisLimits(maxRows: 5)];
        yield 'queries' => [new AnalysisLimits(maxQueries: 2)];
        yield 'depth' => [new AnalysisLimits(maxDepth: 1)];
    }

    public function test_an_exact_row_limit_does_not_reject_a_complete_result(): void
    {
        $this->createBasicCascade();

        $preview = (new MySqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(maxRows: 6, batchSize: 1)))->preview('users', 15);

        self::assertSame(6, $preview->totalAffectedRows());
    }

    public function test_it_rejects_self_referencing_cascades_even_on_an_empty_branch(): void
    {
        $this->pdo->exec('CREATE TABLE nodes (id INT PRIMARY KEY, parent_id INT, FOREIGN KEY (parent_id) REFERENCES nodes(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO nodes VALUES (1, NULL)');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Cyclic cascade');

        (new MySqlCascadeAnalyzer($this->pdo))->preview('nodes', 1);
    }

    public function test_it_rejects_a_cycle_across_multiple_tables(): void
    {
        $this->pdo->exec('CREATE TABLE first (id INT PRIMARY KEY, second_id INT) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE second (id INT PRIMARY KEY, first_id INT, FOREIGN KEY (first_id) REFERENCES first(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('ALTER TABLE first ADD FOREIGN KEY (second_id) REFERENCES second(id) ON DELETE CASCADE');
        $this->pdo->exec('INSERT INTO first VALUES (1, NULL)');
        $this->expectException(UnsupportedSchema::class);

        (new MySqlCascadeAnalyzer($this->pdo))->preview('first', 1);
    }

    public function test_it_rejects_composite_cascade_constraints(): void
    {
        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY, a INT, b INT, UNIQUE KEY pair_key (a, b)) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE children (id INT PRIMARY KEY, a INT, b INT, FOREIGN KEY (a, b) REFERENCES parents(a, b) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO parents VALUES (1, 10, 20)');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Composite cascade');

        (new MySqlCascadeAnalyzer($this->pdo))->preview('parents', 1);
    }

    public function test_it_rejects_composite_or_missing_primary_keys_on_reachable_tables(): void
    {
        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE children (a INT, b INT, parent_id INT, PRIMARY KEY (a, b), FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO parents VALUES (1)');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('single integer or string primary key');

        (new MySqlCascadeAnalyzer($this->pdo))->preview('parents', 1);
    }

    public function test_it_rejects_cross_schema_cascades_visible_to_the_connection(): void
    {
        $otherSchema = ReadConnection::quote($this->createSchema());
        $schema = ReadConnection::quote($this->schema);
        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec("CREATE TABLE {$otherSchema}.children (id INT PRIMARY KEY, parent_id INT, FOREIGN KEY (parent_id) REFERENCES {$schema}.parents(id) ON DELETE CASCADE) ENGINE=InnoDB");
        $this->pdo->exec('INSERT INTO parents VALUES (1)');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Cross-schema');

        (new MySqlCascadeAnalyzer($this->pdo))->preview('parents', 1);
    }

    public function test_it_rejects_disabled_foreign_key_checks(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->expectException(UnsupportedDatabase::class);

        (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15);
    }

    public function test_it_runs_inside_a_read_only_transaction(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('START TRANSACTION READ ONLY');

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15);

        self::assertSame(6, $preview->totalAffectedRows());
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }

    #[DataProvider('readOnlyPrivileges')]
    public function test_read_only_accounts_require_visible_foreign_key_metadata(string $privileges): void
    {
        $this->createBasicCascade();
        $username = 'cp_select_'.bin2hex(random_bytes(5));
        $this->admin->exec("CREATE USER '{$username}'@'%' IDENTIFIED BY 'test-only'");

        try {
            $schema = ReadConnection::quote($this->schema);
            $this->admin->exec("GRANT {$privileges} ON {$schema}.* TO '{$username}'@'%'");
            $pdo = new PDO(getenv('CASCADE_PREVIEW_MYSQL_DSN'), $username, 'test-only', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('USE '.$schema);

            if ($privileges === 'SELECT' && stripos($this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION), 'mariadb') !== false) {
                $this->expectException(PreviewException::class);
                $this->expectExceptionMessage('REFERENCES privileges');
            }

            self::assertSame(6, (new MySqlCascadeAnalyzer($pdo))->preview('users', 15)->totalAffectedRows());
        } finally {
            $this->admin->exec("DROP USER '{$username}'@'%'");
        }
    }

    public static function readOnlyPrivileges(): iterable
    {
        yield 'SELECT only' => ['SELECT'];
        yield 'SELECT and metadata visibility' => ['SELECT, REFERENCES'];
    }

    public function test_an_unrelated_unsupported_table_does_not_block_the_preview(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE unrelated (id INT PRIMARY KEY, parent_id INT, FOREIGN KEY (parent_id) REFERENCES unrelated(id) ON DELETE CASCADE) ENGINE=InnoDB');

        self::assertSame(6, (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15)->totalAffectedRows());
    }

    public function test_a_missing_primary_key_is_rejected(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT NOT NULL UNIQUE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO users VALUES (15)');
        $this->expectException(UnsupportedSchema::class);

        (new MySqlCascadeAnalyzer($this->pdo))->preview('users', 15);
    }

    public function test_table_name_injection_does_not_execute_as_sql(): void
    {
        $this->createBasicCascade();

        try {
            (new MySqlCascadeAnalyzer($this->pdo))->preview('users`; DROP TABLE users; --', 15);
            self::fail('Expected an unknown physical table to be rejected.');
        } catch (UnsupportedSchema) {
            self::assertSame(2, $this->rowCounts(['users'])['users']);
        }
    }

    public function test_unsigned_bigint_keys_above_the_php_integer_limit_remain_exact(): void
    {
        $this->pdo->exec('CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE orders (id INT PRIMARY KEY, user_id BIGINT UNSIGNED, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO users VALUES (18446744073709551615), (18446744073709551614)');
        $this->pdo->exec('INSERT INTO orders VALUES (1, 18446744073709551615), (2, 18446744073709551614)');

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('users', '18446744073709551615');

        self::assertSame('18446744073709551615', $preview->rootKey);
        self::assertSame(1, $preview->rowsFor('orders'));
    }

    public function test_binary_keys_and_numeric_table_names_are_supported(): void
    {
        $this->pdo->exec('CREATE TABLE `123` (id VARBINARY(16) PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE `456` (id INT PRIMARY KEY, parent_id VARBINARY(16), FOREIGN KEY (parent_id) REFERENCES `123`(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $key = "\0\xFF\x01binary-key";
        $this->pdo->prepare('INSERT INTO `123` VALUES (?)')->execute([$key]);
        $this->pdo->prepare('INSERT INTO `456` VALUES (1, ?)')->execute([$key]);

        $preview = (new MySqlCascadeAnalyzer($this->pdo))->preview('123', $key);

        self::assertSame(2, $preview->totalAffectedRows());
        self::assertSame(1, $preview->rowsFor('456'));
    }

    public function test_it_rejects_references_to_non_unique_parent_columns(): void
    {
        $version = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

        if (stripos($version, 'mariadb') === false && version_compare($version, '8.4.0', '>=')) {
            $this->pdo->exec('SET SESSION restrict_fk_on_non_standard_key = OFF');
        }

        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY, code INT, INDEX code_index (code)) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE children (id INT PRIMARY KEY, code INT, FOREIGN KEY (code) REFERENCES parents(code) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO parents VALUES (1, 10)');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('single-column unique key');

        (new MySqlCascadeAnalyzer($this->pdo))->preview('parents', 1);
    }

    public function test_the_longest_path_is_limited_even_when_a_subtree_was_already_visited(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE z_middle (id INT PRIMARY KEY, root_id INT, FOREIGN KEY (root_id) REFERENCES roots(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE a_branch (id INT PRIMARY KEY, root_id INT, middle_id INT, FOREIGN KEY (root_id) REFERENCES roots(id) ON DELETE CASCADE, FOREIGN KEY (middle_id) REFERENCES z_middle(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE leaves (id INT PRIMARY KEY, branch_id INT, FOREIGN KEY (branch_id) REFERENCES a_branch(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO roots VALUES (1)');
        $this->expectException(AnalysisLimitExceeded::class);
        $this->expectExceptionMessage('depth limit');

        (new MySqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(maxDepth: 2)))->preview('roots', 1);
    }

    public function test_read_failures_in_silent_pdo_mode_do_not_become_empty_reports(): void
    {
        $this->createBasicCascade();
        $username = 'cp_read_'.bin2hex(random_bytes(5));
        $this->admin->exec("CREATE USER '{$username}'@'%' IDENTIFIED BY 'test-only'");

        try {
            $schema = ReadConnection::quote($this->schema);
            // INSERT exposes table metadata, but does not permit preview SELECT queries.
            $this->admin->exec("GRANT INSERT ON {$schema}.* TO '{$username}'@'%'");
            $pdo = new PDO(getenv('CASCADE_PREVIEW_MYSQL_DSN'), $username, 'test-only', [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);
            $pdo->exec('USE '.$schema);
            $this->expectException(PreviewException::class);
            $this->expectExceptionMessage('A preview read query failed.');

            (new MySqlCascadeAnalyzer($pdo))->preview('users', 15);
        } finally {
            $this->admin->exec("DROP USER '{$username}'@'%'");
        }
    }
}
