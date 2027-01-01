<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\JsonFile;
use JsonException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class JsonFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/json-file-test-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_it_decodes_a_json_file_to_arrays(): void
    {
        $path = $this->directory.'/criteria.json';
        file_put_contents($path, '{"version": "v1", "root": {"instructions": "x"}}');

        $this->assertSame(['version' => 'v1', 'root' => ['instructions' => 'x']], JsonFile::decode($path, 'test criteria'));
    }

    public function test_a_missing_file_names_the_label_and_path(): void
    {
        $path = $this->directory.'/missing.json';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("The test criteria file [{$path}] cannot be read.");

        JsonFile::decode($path, 'test criteria');
    }

    public function test_invalid_json_names_the_label_and_path_and_keeps_the_parse_error(): void
    {
        $path = $this->directory.'/broken.json';
        file_put_contents($path, '{not json');

        try {
            JsonFile::decode($path, 'test criteria');
            $this->fail('Invalid JSON was decoded.');
        } catch (RuntimeException $e) {
            $this->assertSame("The test criteria file [{$path}] is not valid JSON.", $e->getMessage());
            $this->assertInstanceOf(JsonException::class, $e->getPrevious());
        }
    }
}
