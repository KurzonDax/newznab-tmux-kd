<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LoadsMigrationFiles;
use Tests\TestCase;

/**
 * Issue #1342: the article anchors lost their only reader when the header re-scan went, so the
 * drop migration takes them off `releases` and off the `collections` rows they were copied from.
 *
 * Both tables start in their shape from before the migration that added the anchors; running
 * that migration gives the shape the drop migration meets on an install.
 */
final class ArticleAnchorsDropMigrationTest extends TestCase
{
    use LoadsMigrationFiles;

    private const string ADD_MIGRATION = '2026_08_21_120000_add_declared_files_and_article_anchors.php';

    private const string DROP_MIGRATION = '2027_01_02_120000_drop_article_anchors.php';

    /** Both tables are built as they were before the drop migration. */
    protected function historicalSchema(): ?array
    {
        return ['migration' => self::DROP_MIGRATION, 'tables' => ['releases', 'collections']];
    }

    public function test_up_drops_the_anchors_and_keeps_every_other_column_and_value(): void
    {
        $this->buildTablesWithAnchors();
        $migration = $this->migration(self::DROP_MIGRATION);

        $migration->up();

        $this->assertSame(['id', 'totalpart', 'declaredfiles'], Schema::getColumnListing('releases'));
        $this->assertSame(['id', 'totalfiles', 'declaredfiles'], Schema::getColumnListing('collections'));
        $this->assertSame(['id' => 7, 'totalpart' => 12, 'declaredfiles' => 11], (array) DB::table('releases')->sole());
        $this->assertSame(['id' => 9, 'totalfiles' => 5, 'declaredfiles' => 5], (array) DB::table('collections')->sole());

        $migration->up();
        $this->assertSame(['id', 'totalpart', 'declaredfiles'], Schema::getColumnListing('releases'), 'A rerun must change nothing.');
        $this->assertSame(['id', 'totalfiles', 'declaredfiles'], Schema::getColumnListing('collections'), 'A rerun must change nothing.');
    }

    public function test_down_restores_the_anchors_as_the_add_migration_made_them(): void
    {
        $this->buildTablesWithAnchors();
        $before = ['releases' => $this->columns('releases'), 'collections' => $this->columns('collections')];
        $migration = $this->migration(self::DROP_MIGRATION);
        $migration->up();

        $migration->down();

        foreach ($before as $table => $columns) {
            $this->assertSame($columns, $this->columns($table), $table);
        }
        $this->assertSame([7, 12, 11], array_slice(array_values((array) DB::table('releases')->sole()), 0, 3));

        $migration->down();
        $this->assertSame($before['releases'], $this->columns('releases'), 'A second rollback must change nothing.');
    }

    /** The two tables as the add migration leaves them, one row in each. */
    private function buildTablesWithAnchors(): void
    {
        Schema::create('releases', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('totalpart')->default(0);
        });
        Schema::create('collections', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('totalfiles')->default(0);
        });
        DB::table('collections')->insert(['id' => 9, 'totalfiles' => 5]);

        $add = $this->migration(self::ADD_MIGRATION);
        $this->assertInstanceOf(Migration::class, $add);
        $add->up();

        DB::table('releases')->insert(['id' => 7, 'totalpart' => 12, 'declaredfiles' => 11]);
        $this->assertCount(5, Schema::getColumnListing('releases'), 'The add migration gives releases its anchors.');
        $this->assertCount(5, Schema::getColumnListing('collections'), 'The add migration gives collections its anchors.');
    }

    /** @return list<array{string, string, bool}> Name, type and nullability, in table order. */
    private function columns(string $table): array
    {
        return array_map(static fn (array $column): array => [$column['name'], $column['type_name'], $column['nullable']], Schema::getColumns($table));
    }
}
