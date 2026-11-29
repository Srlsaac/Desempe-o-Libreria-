<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenLibraryService
{
    private const URL = 'https://openlibrary.org/api/books';

    /**
     * Busca un libro por ISBN.
     * Devuelve ['status' => 'ok' | 'not_found' | 'unavailable', 'data' => array|null]
     */
    public function findByIsbn(string $isbn): array
    {
        $key = "openlibrary:isbn:{$isbn}";

        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()
                ->withUserAgent('LibreApp/1.0 (libre.boats)')
                ->connectTimeout(3)
                ->timeout(5)
                ->retry(2, 300, function (Throwable $e) {
                    return $e instanceof ConnectionException
                        || ($e instanceof RequestException && $e->response->serverError());
                })
                ->get(self::URL, [
                    'bibkeys' => "ISBN:{$isbn}",
                    'format' => 'json',
                    'jscmd' => 'data',
                ]);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Open Library no disponible: '.$e->getMessage(), ['isbn' => $isbn]);

            return ['status' => 'unavailable', 'data' => null];
        }

        $json = $response->json();
        $item = is_array($json) ? ($json["ISBN:{$isbn}"] ?? null) : null;

        if (! $item) {
            $result = ['status' => 'not_found', 'data' => null];
            Cache::put($key, $result, now()->addHour());

            return $result;
        }

        $result = ['status' => 'ok', 'data' => $this->format($isbn, $item)];
        Cache::put($key, $result, now()->addDay());

        return $result;
    }

    private function format(string $isbn, array $item): array
    {
        return [
            'isbn' => $isbn,
            'title' => $item['title'] ?? null,
            'subtitle' => $item['subtitle'] ?? null,
            'authors' => array_column($item['authors'] ?? [], 'name'),
            'publishers' => array_column($item['publishers'] ?? [], 'name'),
            'publish_date' => $item['publish_date'] ?? null,
            'number_of_pages' => $item['number_of_pages'] ?? null,
            'subjects' => array_slice(array_column($item['subjects'] ?? [], 'name'), 0, 5),
            'cover_url' => $item['cover']['medium'] ?? null,
            'open_library_url' => $item['url'] ?? null,
            'source' => 'Open Library',
        ];
    }
}