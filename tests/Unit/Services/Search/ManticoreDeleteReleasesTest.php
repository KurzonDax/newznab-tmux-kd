<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Search;

use Manticoresearch\Client;
use Manticoresearch\Table;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsManticoreDriver;
use Tests\TestCase;

final class ManticoreDeleteReleasesTest extends TestCase
{
    use BuildsManticoreDriver;

    #[Test]
    public function delete_releases_uses_document_api_not_sql(): void
    {
        $table = $this->createMock(Table::class);
        $table->expects($this->once())
            ->method('deleteDocumentsByIds')
            ->with([149331415, 42]);

        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('table')
            ->with('releases_rt')
            ->willReturn($table);
        $client->expects($this->never())->method('sql');

        $driver = $this->manticoreDriver($client);

        $driver->deleteReleases([149331415, 42, 0, 149331415]);
    }

    #[Test]
    public function delete_releases_skips_empty_id_list(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->never())->method('table');
        $client->expects($this->never())->method('sql');

        $driver = $this->manticoreDriver($client);

        $driver->deleteReleases([0, -1]);
    }
}
