<?php

namespace Tests\Support;

use App\Enums\HeaderScanDirection;
use App\Services\Binaries\BinariesConfig;
use App\Services\Binaries\HeaderParser;
use App\Services\Binaries\HeaderStorageService;
use App\Services\Binaries\MissedPartHandler;

class TestBinariesHarness
{
    private array $testGroupMySQL = [];

    private HeaderParser $testHeaderParser;

    private HeaderStorageService $testHeaderStorage;

    private MissedPartHandler $testMissedPartHandler;

    public function __construct(int $headerChunkSize = 500)
    {
        // Create a minimal config that doesn't require database access
        $config = new BinariesConfig(
            messageBuffer: 50000,
            compressedHeaders: false,
            partRepair: true,
            newGroupScanByDays: false,
            newGroupMessagesToScan: 50000,
            newGroupDaysToScan: 3,
            partRepairLimit: 15000,
            partRepairMaxTries: 3,
            headerChunkSize: $headerChunkSize,
            sqlChunkSize: 500,
            echoCli: false
        );

        $this->testHeaderParser = new HeaderParser(new NeverBlacklistedService);
        $this->testHeaderStorage = new HeaderStorageService(config: $config);
        $this->testMissedPartHandler = new MissedPartHandler(
            $config->partRepairLimit,
            $config->partRepairMaxTries
        );
    }

    // Expose protected method for direct testing via new service.
    public function publicStoreHeaders(array $headers, HeaderScanDirection $direction = HeaderScanDirection::Head): void
    {
        if (empty($this->testGroupMySQL)) {
            $this->testGroupMySQL = ['id' => 1, 'name' => 'alt.test'];
        }

        $parsedHeaders = $this->testHeaderParser->parse($headers, $this->testGroupMySQL['name'])['headers'];

        $this->testHeaderStorage->store($parsedHeaders, $this->testGroupMySQL, true, $direction);
    }

    // Simulate scan path minimally to test rollback + part repair queue logic without NNTP.
    public function simulateScan(array $headers, array $group, bool $enablePartRepair = true, HeaderScanDirection $direction = HeaderScanDirection::Head): void
    {
        $this->testGroupMySQL = $group;

        $parsedHeaders = $this->testHeaderParser->parse($headers, $group['name'])['headers'];

        // Normal path: process and insert.
        $failedInserts = $this->testHeaderStorage->store($parsedHeaders, $group, $enablePartRepair, $direction)->uniqueFailedNumbers();

        if ($enablePartRepair && ! empty($failedInserts)) {
            $this->testMissedPartHandler->addMissingParts($failedInserts, $group['id']);
        }
    }
}
