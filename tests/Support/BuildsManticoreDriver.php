<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Search\Drivers\ManticoreSearchDriver;
use Manticoresearch\Client;

trait BuildsManticoreDriver
{
    /**
     * A Manticore driver on the fixture host and indexes that talks to the given client.
     *
     * @param  array<string, mixed>  $config  Driver settings added to (or replacing) the fixture host, port and indexes.
     */
    protected function manticoreDriver(Client $client, array $config = []): ManticoreSearchDriver
    {
        $driver = new ManticoreSearchDriver(array_replace([
            'host' => '127.0.0.1',
            'port' => 9308,
            'indexes' => ['releases' => 'releases_rt', 'predb' => 'predb_rt'],
        ], $config));
        $driver->manticoreSearch = $client;

        return $driver;
    }
}
