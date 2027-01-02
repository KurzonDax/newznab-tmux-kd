<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\UpdateReleasesIndexSchema;
use App\Services\Search\Support\ManticoreIndexRegistry;
use Illuminate\Console\OutputStyle;
use Manticoresearch\Client as ManticoreClient;
use Manticoresearch\Table;
use Mockery;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * `nntmux:update-releases-index --add-fields` adds each missing `releases_rt` column with the
 * type a new table gets from the registry (issue #1370).
 */
final class UpdateReleasesIndexSchemaAddFieldsTest extends TestCase
{
    public function test_signed_status_columns_are_added_as_bigint_and_imdbid_as_string(): void
    {
        $alterations = $this->manticoreAlterations(['id' => ['Type' => 'bigint'], 'name' => ['Type' => 'text']]);

        $this->assertContains(['add', 'passwordstatus', 'bigint'], $alterations);
        $this->assertContains(['add', 'haspreview', 'bigint'], $alterations);
        $this->assertContains(['add', 'imdbid', 'string'], $alterations);
    }

    public function test_every_added_column_gets_the_registry_type(): void
    {
        $registry = ManticoreIndexRegistry::definitions()['releases']['columns'];
        $alterations = $this->manticoreAlterations(['id' => ['Type' => 'bigint'], 'name' => ['Type' => 'text']]);

        $this->assertNotEmpty($alterations);
        foreach ($alterations as [$operation, $column, $type]) {
            $this->assertSame('add', $operation);
            $this->assertArrayHasKey($column, $registry, "{$column} is not a registry column");
            $this->assertSame(
                $registry[$column]['type'],
                $type === 'int' ? 'integer' : $type,
                "{$column} is added as {$type}"
            );
        }
    }

    /**
     * The columns `nntmux:update-releases-index --add-fields` adds to a table with the given columns.
     *
     * @param  array<string, array{Type: string}>  $columns
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function manticoreAlterations(array $columns): array
    {
        $alterations = [];
        $table = Mockery::mock(Table::class);
        $table->shouldReceive('describe')->andReturn($columns);
        $table->shouldReceive('alter')->andReturnUsing(function (string $operation, string $column, string $type) use (&$alterations): array {
            $alterations[] = [$operation, $column, $type];

            return [];
        });
        $client = Mockery::mock(ManticoreClient::class);
        $client->shouldReceive('table')->with('releases_rt')->andReturn($table);

        $command = $this->app->make(UpdateReleasesIndexSchema::class);
        $command->setLaravel($this->app);
        $input = new ArrayInput(['--add-fields' => true], $command->getDefinition());
        $input->setInteractive(false);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, new BufferedOutput));
        (new ReflectionProperty($command, 'client'))->setValue($command, $client);
        $this->assertSame(0, (new ReflectionMethod($command, 'addNewFields'))->invoke($command));

        return $alterations;
    }
}
