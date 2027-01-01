<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

final class NntmuxSearchDiagCommandTest extends SearchConsoleCommandTestCase
{
    public function test_search_diag_exits_failure_when_driver_is_not_manticore(): void
    {
        config(['search.default' => 'unsupported']);

        $this->artisan('nntmux:search-diag', ['ids' => ['1']])
            ->expectsOutputToContain('This command only supports SEARCH_DRIVER=manticore.')
            ->doesntExpectOutputToContain('Manticore is not reachable')
            ->assertExitCode(1);
    }
}
