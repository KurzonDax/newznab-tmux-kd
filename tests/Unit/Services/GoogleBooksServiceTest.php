<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\BookProviderException;
use App\Services\GoogleBooksService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class GoogleBooksServiceTest extends TestCase
{
    public function test_search_books_maps_google_books_payload(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'items' => [[
                    'id' => 'gbook1',
                    'volumeInfo' => [
                        'title' => 'The Pragmatic Programmer',
                        'authors' => ['Andrew Hunt', 'David Thomas'],
                        'publisher' => 'Addison-Wesley',
                        'publishedDate' => '1999-10-20',
                        'pageCount' => 352,
                        'description' => '<p>Classic software engineering guidance.</p>',
                        'categories' => ['Computers'],
                        'industryIdentifiers' => [
                            ['type' => 'ISBN_13', 'identifier' => '9780201616224'],
                            ['type' => 'ISBN_10', 'identifier' => '020161622X'],
                        ],
                        'imageLinks' => [
                            'thumbnail' => 'https://example.com/cover.jpg',
                        ],
                    ],
                ]],
            ])),
        ]);

        $service = new GoogleBooksService(
            new Client(['handler' => HandlerStack::create($mock)]),
            null
        );

        $books = $service->searchBooks('pragmatic programmer');

        $this->assertCount(1, $books);
        $this->assertSame('The Pragmatic Programmer', $books[0]['title']);
        $this->assertSame('Andrew Hunt, David Thomas', $books[0]['author']);
        $this->assertSame('9780201616224', $books[0]['isbn']);
        $this->assertSame('020161622X', $books[0]['ean']);
        $this->assertSame('googlebooks:9780201616224', $books[0]['asin']);
    }

    public function test_a_year_only_publish_date_is_stored_as_january_first(): void
    {
        $this->assertSame('2008-01-01', $this->publishDateFor('2008'));
    }

    public function test_a_full_publish_date_is_stored_unchanged(): void
    {
        $this->assertSame('2015-06-09', $this->publishDateFor('2015-06-09'));
    }

    public function test_a_blank_api_key_sends_no_key_parameter(): void
    {
        $mock = new MockHandler([new Response(200, [], json_encode(['items' => []]))]);
        $service = new GoogleBooksService(new Client(['handler' => HandlerStack::create($mock)]), '');

        $this->assertTrue($service->isConfigured());

        $service->searchBooks('blank key probe');

        parse_str((string) $mock->getLastRequest()?->getUri()->getQuery(), $query);
        $this->assertSame('blank key probe', $query['q'] ?? null);
        $this->assertArrayNotHasKey('key', $query);
    }

    public function test_server_error_is_reported_as_provider_unavailability(): void
    {
        $service = new GoogleBooksService(
            new Client([
                'handler' => HandlerStack::create(new MockHandler([new Response(503)])),
                'http_errors' => false,
            ]),
            null
        );

        $this->expectException(BookProviderException::class);

        $service->searchBooks('unavailable query');
    }

    private function publishDateFor(string $publishedDate): ?string
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'items' => [[
                    'id' => 'gbook1',
                    'volumeInfo' => [
                        'title' => 'Clean Code',
                        'authors' => ['Robert C. Martin'],
                        'publishedDate' => $publishedDate,
                        'industryIdentifiers' => [
                            ['type' => 'ISBN_13', 'identifier' => '9780132350884'],
                        ],
                    ],
                ]],
            ])),
        ]);

        $service = new GoogleBooksService(
            new Client(['handler' => HandlerStack::create($mock)]),
            null
        );

        $books = $service->searchBooks('clean code');

        $this->assertCount(1, $books);

        return $books[0]['publishdate'];
    }
}
