<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleBooksService
{
    protected string $baseUrl;

    protected ?string $apiKey;

    protected string $openLibraryBaseUrl;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.google_books.base_url', 'https://www.googleapis.com/books/v1');
        $this->apiKey = config('services.google_books.api_key');
        $this->openLibraryBaseUrl = (string) config('services.open_library.base_url', 'https://openlibrary.org');
    }

    /**
     * Search books in Google Books API or Open Library.
     *
     * @return array<string, mixed>
     */
    public function search(string $query, int $maxResults = 10, int $startIndex = 0): array
    {
        $params = [
            'q' => $query,
            'maxResults' => min(max($maxResults, 1), 40),
            'startIndex' => max($startIndex, 0),
        ];

        if (! empty($this->apiKey)) {
            $params['key'] = $this->apiKey;

            try {
                $response = Http::withoutVerifying()
                    ->timeout(8)
                    ->get("{$this->baseUrl}/volumes", $params);

                if ($response->successful()) {
                    $data = $response->json();
                    $rawItems = $data['items'] ?? [];

                    $items = array_map(function (array $rawItem): array {
                        return $this->formatVolume($rawItem);
                    }, $rawItems);

                    return [
                        'total_items' => (int) ($data['totalItems'] ?? count($items)),
                        'items' => $items,
                    ];
                }
            } catch (\Throwable) {
                // Fall through to Open Library / fallback
            }
        }

        // Query Open Library (no API key required)
        $openLibraryResults = $this->searchOpenLibrary($query, $maxResults, $startIndex);
        if (! empty($openLibraryResults['items'])) {
            return $openLibraryResults;
        }

        return $this->fallbackSearch($query, $maxResults);
    }

    /**
     * Search ONLY real external book APIs (Google Books or Open Library) with short caching.
     * Never returns offline fixture volumes, ensuring AI recommendations reference real books.
     *
     * @return array{total_items: int, items: array<int, array<string, mixed>>}
     */
    public function searchRealBooks(string $query, int $maxResults = 8, int $startIndex = 0): array
    {
        $normalized = strtolower(trim($query));
        if ($normalized === '') {
            return ['total_items' => 0, 'items' => []];
        }

        $maxResults = min(max($maxResults, 1), 20);
        $startIndex = max($startIndex, 0);
        $cacheKey = 'real_books_search:'.md5("{$normalized}|{$maxResults}|{$startIndex}");

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['items'])) {
            return $cached;
        }

        $result = ['total_items' => 0, 'items' => []];

        if (! empty($this->apiKey)) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(6)
                    ->get("{$this->baseUrl}/volumes", [
                        'q' => $query,
                        'maxResults' => $maxResults,
                        'startIndex' => $startIndex,
                        'key' => $this->apiKey,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    $rawItems = $data['items'] ?? [];
                    $items = array_map(
                        fn (array $rawItem): array => $this->formatVolume($rawItem),
                        array_filter($rawItems, 'is_array')
                    );

                    if (! empty($items)) {
                        $result = [
                            'total_items' => (int) ($data['totalItems'] ?? count($items)),
                            'items' => array_values($items),
                        ];
                    }
                }
            } catch (\Throwable) {
                // Fall through to Open Library
            }
        }

        if (empty($result['items'])) {
            $ol = $this->searchOpenLibrary($query, $maxResults, $startIndex);
            if (! empty($ol['items'])) {
                $result = $ol;
            }
        }

        if (! empty($result['items'])) {
            Cache::put($cacheKey, $result, now()->addMinutes(15));
        }

        return $result;
    }

    /**
     * Retrieve a single volume by ID (Google Books or Open Library).
     *
     * @return array<string, mixed>|null
     */
    public function findVolume(string $googleBookId): ?array
    {
        if (! empty($this->apiKey)) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(8)
                    ->get("{$this->baseUrl}/volumes/{$googleBookId}", ['key' => $this->apiKey]);

                if ($response->status() === 404) {
                    return null;
                }

                if ($response->successful()) {
                    return $this->formatVolume($response->json());
                }
            } catch (\Throwable) {
                // Fall through
            }
        }

        // Try Open Library lookup
        $openLibraryVolume = $this->findOpenLibraryVolume($googleBookId);
        if ($openLibraryVolume !== null) {
            return $openLibraryVolume;
        }

        return $this->fallbackFindVolume($googleBookId);
    }

    /**
     * Search books via Open Library Search API.
     *
     * @return array<string, mixed>
     */
    public function searchOpenLibrary(string $query, int $maxResults = 10, int $startIndex = 0): array
    {
        try {
            $response = Http::withoutVerifying()
                ->timeout(8)
                ->get("{$this->openLibraryBaseUrl}/search.json", [
                    'q' => $query,
                    'limit' => min(max($maxResults, 1), 40),
                    'offset' => max($startIndex, 0),
                    'fields' => 'key,title,subtitle,author_name,isbn,subject,number_of_pages_median,first_publish_year,publisher,cover_i,first_sentence,ratings_average,ratings_count',
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $docs = $data['docs'] ?? [];

                $items = array_map(function (array $doc): array {
                    return $this->formatOpenLibraryDoc($doc);
                }, $docs);

                return [
                    'total_items' => (int) ($data['numFound'] ?? count($items)),
                    'items' => $items,
                ];
            }
        } catch (\Throwable) {
            // Fall through
        }

        return [
            'total_items' => 0,
            'items' => [],
        ];
    }

    /**
     * Find volume from Open Library by Work ID or Key.
     *
     * @return array<string, mixed>|null
     */
    public function findOpenLibraryVolume(string $workId): ?array
    {
        $cleanId = ltrim(str_replace('/works/', '', $workId), '/');

        try {
            $response = Http::withoutVerifying()
                ->timeout(8)
                ->get("{$this->openLibraryBaseUrl}/search.json", [
                    'q' => "key:/works/{$cleanId}",
                    'limit' => 1,
                    'fields' => 'key,title,subtitle,author_name,isbn,subject,number_of_pages_median,first_publish_year,publisher,cover_i,first_sentence,ratings_average,ratings_count',
                ]);

            if ($response->successful()) {
                $docs = $response->json('docs', []);
                if (! empty($docs[0])) {
                    return $this->formatOpenLibraryDoc($docs[0]);
                }
            }

            // Direct work fetch fallback
            $workResponse = Http::withoutVerifying()
                ->timeout(8)
                ->get("{$this->openLibraryBaseUrl}/works/{$cleanId}.json");

            if ($workResponse->successful()) {
                $workData = $workResponse->json();
                $description = null;
                if (! empty($workData['description'])) {
                    $description = is_array($workData['description']) ? ($workData['description']['value'] ?? null) : (string) $workData['description'];
                } elseif (! empty($workData['first_sentence'])) {
                    $description = is_array($workData['first_sentence']) ? ($workData['first_sentence']['value'] ?? null) : (string) $workData['first_sentence'];
                }

                $cover = $workData['covers'][0] ?? null;

                return [
                    'google_book_id' => $cleanId,
                    'title' => (string) ($workData['title'] ?? 'Untitled'),
                    'subtitle' => $workData['subtitle'] ?? null,
                    'authors' => 'Open Library Contributor',
                    'description' => $description,
                    'isbn' => null,
                    'categories' => array_slice($workData['subjects'] ?? [], 0, 5),
                    'page_count' => null,
                    'published_date' => $workData['first_publish_date'] ?? null,
                    'publisher' => null,
                    'language' => 'en',
                    'thumbnail' => $cover ? "https://covers.openlibrary.org/b/id/{$cover}-M.jpg" : null,
                ];
            }
        } catch (\Throwable) {
            // Fall through
        }

        return null;
    }

    /**
     * Standardize Open Library API document payload.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function formatOpenLibraryDoc(array $doc): array
    {
        $key = (string) ($doc['key'] ?? '');
        $id = str_replace('/works/', '', $key);

        $coverId = $doc['cover_i'] ?? null;
        $thumbnail = $coverId ? "https://covers.openlibrary.org/b/id/{$coverId}-M.jpg" : null;

        $authors = $doc['author_name'] ?? [];
        $authorsString = is_array($authors) ? implode(', ', $authors) : (string) $authors;

        $isbns = $doc['isbn'] ?? [];
        $isbn = null;
        if (is_array($isbns)) {
            foreach ($isbns as $candidate) {
                if (strlen((string) $candidate) === 13) {
                    $isbn = (string) $candidate;
                    break;
                }
            }
            if ($isbn === null && count($isbns) > 0) {
                $isbn = (string) $isbns[0];
            }
        }

        $publishers = $doc['publisher'] ?? [];
        $publisher = is_array($publishers) && count($publishers) > 0 ? (string) $publishers[0] : null;

        $publishedYear = $doc['first_publish_year'] ?? null;
        $publishedDate = $publishedYear ? (string) $publishedYear : null;

        $description = null;
        if (! empty($doc['first_sentence'])) {
            $description = is_array($doc['first_sentence']) ? (string) $doc['first_sentence'][0] : (string) $doc['first_sentence'];
        }

        $categories = array_slice($doc['subject'] ?? [], 0, 5);

        return [
            'google_book_id' => $id ?: $key,
            'title' => (string) ($doc['title'] ?? ''),
            'subtitle' => $doc['subtitle'] ?? null,
            'authors' => $authorsString ?: 'Unknown Author',
            'description' => $description,
            'isbn' => $isbn,
            'categories' => $categories,
            'page_count' => isset($doc['number_of_pages_median']) ? (int) $doc['number_of_pages_median'] : null,
            'published_date' => $publishedDate,
            'publisher' => $publisher,
            'language' => 'en',
            'thumbnail' => $thumbnail,
            'rating' => isset($doc['ratings_average']) && is_numeric($doc['ratings_average'])
                ? round((float) $doc['ratings_average'], 1)
                : null,
            'ratings_count' => isset($doc['ratings_count']) && is_numeric($doc['ratings_count'])
                ? (int) $doc['ratings_count']
                : null,
        ];
    }

    /**
     * Curated catalog fallback for offline/rate-limited/SSL environments.
     *
     * @return array<string, mixed>
     */
    protected function fallbackSearch(string $query, int $maxResults = 10): array
    {
        $sampleBooks = $this->curatedVolumes();
        $q = strtolower(trim($query));

        $filtered = array_values(array_filter($sampleBooks, function (array $book) use ($q): bool {
            if (empty($q)) {
                return true;
            }

            return str_contains(strtolower($book['title']), $q)
                || str_contains(strtolower($book['authors']), $q)
                || str_contains(strtolower((string) $book['isbn']), $q)
                || str_contains(strtolower(implode(' ', $book['categories'])), $q);
        }));

        if (empty($filtered)) {
            $filtered = $sampleBooks;
        }

        $slice = array_slice($filtered, 0, $maxResults);

        return [
            'total_items' => count($filtered),
            'items' => $slice,
        ];
    }

    /**
     * Find volume from curated fallback list.
     *
     * @return array<string, mixed>|null
     */
    protected function fallbackFindVolume(string $googleBookId): ?array
    {
        foreach ($this->curatedVolumes() as $book) {
            if ($book['google_book_id'] === $googleBookId) {
                return $book;
            }
        }

        return null;
    }

    /**
     * Curated standard library volume fixtures.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function curatedVolumes(): array
    {
        return [
            [
                'google_book_id' => 'clean-code-rcm',
                'title' => 'Clean Code: A Handbook of Agile Software Craftsmanship',
                'subtitle' => 'Agile Software Craftsmanship',
                'authors' => 'Robert C. Martin',
                'description' => 'Even bad code can function. But if code isn’t clean, it can bring a development organization to its knees.',
                'isbn' => '9780132350884',
                'categories' => ['Computer Science', 'Software Engineering'],
                'page_count' => 464,
                'published_date' => '2008-08-01',
                'publisher' => 'Prentice Hall',
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1532012164546-f432f2e3edd4?w=300',
            ],
            [
                'google_book_id' => 'pragmatic-programmer-ht',
                'title' => 'The Pragmatic Programmer: Your Journey to Mastery',
                'subtitle' => '20th Anniversary Edition',
                'authors' => 'David Thomas, Andrew Hunt',
                'description' => 'The Pragmatic Programmer is one of those rare tech books you’ll read, re-read, and read again over the years.',
                'isbn' => '9780135957059',
                'categories' => ['Computer Science', 'Programming'],
                'page_count' => 352,
                'published_date' => '2019-09-13',
                'publisher' => 'Addison-Wesley Professional',
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?w=300',
            ],
            [
                'google_book_id' => 'design-patterns-gof',
                'title' => 'Design Patterns: Elements of Reusable Object-Oriented Software',
                'subtitle' => 'Elements of Reusable Object-Oriented Software',
                'authors' => 'Erich Gamma, Richard Helm, Ralph Johnson, John Vlissides',
                'description' => 'Capturing a wealth of experience about the design of object-oriented software, four top-notch designers present a catalog of simple and succinct solutions.',
                'isbn' => '9780201633610',
                'categories' => ['Computer Science', 'Software Architecture'],
                'page_count' => 395,
                'published_date' => '1994-10-31',
                'publisher' => 'Addison-Wesley Professional',
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1512820790803-83ca734da794?w=300',
            ],
            [
                'google_book_id' => 'ai-modern-approach-rn',
                'title' => 'Artificial Intelligence: A Modern Approach',
                'subtitle' => 'Global Edition',
                'authors' => 'Stuart Russell, Peter Norvig',
                'description' => 'The most comprehensive, up-to-date introduction to the theory and practice of artificial intelligence.',
                'isbn' => '9780134610993',
                'categories' => ['Artificial Intelligence', 'Computer Science'],
                'page_count' => 1152,
                'published_date' => '2020-04-28',
                'publisher' => 'Pearson',
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1507668077129-56e32842fceb?w=300',
            ],
            [
                'google_book_id' => 'refactoring-fowler',
                'title' => 'Refactoring: Improving the Design of Existing Code',
                'subtitle' => 'Second Edition',
                'authors' => 'Martin Fowler',
                'description' => 'For more than twenty years, serious programmers have relied on Martin Fowler’s Refactoring to improve codebases.',
                'isbn' => '9780134757599',
                'categories' => ['Computer Science', 'Refactoring'],
                'page_count' => 448,
                'published_date' => '2018-11-20',
                'publisher' => 'Addison-Wesley',
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1497633762265-9d179a990aa6?w=300',
            ],
            [
                'google_book_id' => 'laravel-up-and-running',
                'title' => 'Laravel: Up & Running: A Framework for Building Modern PHP Apps',
                'subtitle' => 'A Framework for Building Modern PHP Apps',
                'authors' => 'Matt Stauffer',
                'description' => 'What sets Laravel apart from other PHP web frameworks? Speed and simplicity, for starters.',
                'isbn' => '9781492041214',
                'categories' => ['Web Development', 'PHP', 'Laravel'],
                'page_count' => 540,
                'published_date' => '2019-04-01',
                'publisher' => "O'Reilly Media",
                'language' => 'en',
                'thumbnail' => 'https://images.unsplash.com/photo-1524995997946-a1c2e315a42f?w=300',
            ],
        ];
    }

    /**
     * Import a book from Google Books directly into local database catalog.
     */
    public function importVolume(string $googleBookId, ?int $categoryId = null, int $initialCopies = 1, string $condition = 'good'): Book
    {
        $volume = $this->findVolume($googleBookId);

        if (! $volume) {
            throw new RuntimeException("Google Book volume not found with ID: {$googleBookId}");
        }

        if ($categoryId === null) {
            $categoryName = ! empty($volume['categories']) ? (string) $volume['categories'][0] : 'General';
            $category = Category::firstOrCreate(['name' => $categoryName]);
            $categoryId = $category->id;
        }

        $book = Book::updateOrCreate(
            ['google_book_id' => $googleBookId],
            [
                'title' => $volume['title'] ?: 'Untitled',
                'authors' => $volume['authors'] ?: 'Unknown Author',
                'description' => $volume['description'] ?: null,
                'isbn' => $volume['isbn'] ?: null,
                'category_id' => $categoryId,
            ]
        );

        $initialCopies = min(max($initialCopies, 0), 50);
        for ($i = 0; $i < $initialCopies; $i++) {
            BookCopy::create([
                'book_id' => $book->id,
                'condition' => $condition,
            ]);
        }

        return $book->load(['category', 'bookCopies']);
    }

    /**
     * Standardize Google Books API volume payload.
     *
     * @param  array<string, mixed>  $rawItem
     * @return array<string, mixed>
     */
    private function formatVolume(array $rawItem): array
    {
        $volumeInfo = $rawItem['volumeInfo'] ?? [];

        // Extract best ISBN (prefer ISBN_13, fallback to ISBN_10)
        $isbn = null;
        $identifiers = $volumeInfo['industryIdentifiers'] ?? [];
        foreach ($identifiers as $id) {
            if (($id['type'] ?? '') === 'ISBN_13') {
                $isbn = $id['identifier'] ?? null;
                break;
            }
            if (($id['type'] ?? '') === 'ISBN_10' && $isbn === null) {
                $isbn = $id['identifier'] ?? null;
            }
        }

        $authors = $volumeInfo['authors'] ?? [];
        $authorsString = is_array($authors) ? implode(', ', $authors) : (string) $authors;

        $thumbnail = $volumeInfo['imageLinks']['thumbnail'] ?? $volumeInfo['imageLinks']['smallThumbnail'] ?? null;
        if (is_string($thumbnail) && str_starts_with($thumbnail, 'http://')) {
            $thumbnail = 'https://'.substr($thumbnail, 7);
        }

        return [
            'google_book_id' => (string) ($rawItem['id'] ?? ''),
            'title' => (string) ($volumeInfo['title'] ?? ''),
            'subtitle' => $volumeInfo['subtitle'] ?? null,
            'authors' => $authorsString,
            'description' => $volumeInfo['description'] ?? null,
            'isbn' => $isbn,
            'categories' => $volumeInfo['categories'] ?? [],
            'page_count' => $volumeInfo['pageCount'] ?? null,
            'published_date' => $volumeInfo['publishedDate'] ?? null,
            'publisher' => $volumeInfo['publisher'] ?? null,
            'language' => $volumeInfo['language'] ?? 'en',
            'thumbnail' => $thumbnail,
            'rating' => isset($volumeInfo['averageRating']) && is_numeric($volumeInfo['averageRating'])
                ? round((float) $volumeInfo['averageRating'], 1)
                : null,
            'ratings_count' => isset($volumeInfo['ratingsCount']) && is_numeric($volumeInfo['ratingsCount'])
                ? (int) $volumeInfo['ratingsCount']
                : null,
        ];
    }
}
