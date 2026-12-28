<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class GeminiService
{
    protected string $baseUrl;

    protected ?string $apiKey;

    protected string $model;

    protected ?string $gatewayBaseUrl;

    protected ?string $gatewayToken;

    protected string $gatewayModel;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $this->apiKey = config('services.gemini.api_key');
        $this->model = (string) config('services.gemini.model', 'gemini-1.5-flash');
        $this->gatewayBaseUrl = config('services.neon_ai_gateway.base_url');
        $this->gatewayToken = config('services.neon_ai_gateway.token');
        $this->gatewayModel = (string) config('services.neon_ai_gateway.model', 'gpt-4o-mini');
    }

    /**
     * List models from the Neon AI Gateway (/v1/models).
     *
     * @return array<string, mixed>
     */
    public function listGatewayModels(): array
    {
        if (empty($this->gatewayBaseUrl) || empty($this->gatewayToken)) {
            throw new \RuntimeException('Neon AI Gateway credentials are not configured.');
        }

        $response = Http::timeout(10)
            ->withToken($this->gatewayToken)
            ->get(rtrim($this->gatewayBaseUrl, '/').'/v1/models');

        if (! $response->successful()) {
            throw new \RuntimeException("Neon AI Gateway /v1/models returned HTTP {$response->status()}");
        }

        return $response->json() ?? [];
    }

    /**
     * Send a raw prompt to Neon AI Gateway (if configured) or Google Gemini API.
     *
     * @param  array<string, mixed>  $options
     */
    public function generateText(string $prompt, array $options = []): string
    {
        $temperature = (float) ($options['temperature'] ?? 0.7);
        $maxTokens = (int) ($options['max_tokens'] ?? 1024);

        if (! empty($this->gatewayBaseUrl) && ! empty($this->gatewayToken)) {
            try {
                $response = Http::timeout(15)
                    ->withToken($this->gatewayToken)
                    ->post(rtrim($this->gatewayBaseUrl, '/').'/v1/chat/completions', [
                        'model' => $options['model'] ?? $this->gatewayModel,
                        'messages' => [
                            ['role' => 'user', 'content' => $prompt],
                        ],
                        'temperature' => $temperature,
                        'max_tokens' => $maxTokens,
                    ]);

                if ($response->successful()) {
                    $content = $response->json('choices.0.message.content', '');
                    if (! empty($content)) {
                        return trim((string) $content);
                    }
                }
            } catch (\Throwable) {
                // Fall through to Gemini / local assistant fallback
            }
        }

        if (! empty($this->apiKey)) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(12)
                    ->post("{$this->baseUrl}/models/{$this->model}:generateContent?key={$this->apiKey}", [
                        'contents' => [
                            [
                                'parts' => [
                                    ['text' => $prompt],
                                ],
                            ],
                        ],
                        'generationConfig' => [
                            'temperature' => $temperature,
                            'maxOutputTokens' => $maxTokens,
                        ],
                    ]);

                if ($response->successful()) {
                    $candidates = $response->json('candidates', []);
                    $text = $candidates[0]['content']['parts'][0]['text'] ?? '';
                    if (! empty($text)) {
                        return trim($text);
                    }
                }
            } catch (\Throwable) {
                // Fall back to intelligent local assistant
            }
        }

        return $this->smartFallback($prompt);
    }

    /**
     * Fallback response generator when GEMINI_API_KEY is not provided or API is unreachable.
     */
    protected function smartFallback(string $prompt): string
    {
        // 1. If asking for JSON recommendations
        if (str_contains($prompt, 'JSON array of objects with the following keys for each book')) {
            return json_encode([
                [
                    'title' => 'Design Patterns: Elements of Reusable Object-Oriented Software',
                    'author' => 'Erich Gamma, Richard Helm, Ralph Johnson, John Vlissides',
                    'genre' => 'Software Architecture',
                    'reason' => 'A foundational work that teaches universal design patterns for building scalable software systems.',
                ],
                [
                    'title' => 'The Pragmatic Programmer: Your Journey to Mastery',
                    'author' => 'David Thomas, Andrew Hunt',
                    'genre' => 'Programming',
                    'reason' => 'Practical career and technical advice covering best practices from code structure to debugging.',
                ],
                [
                    'title' => 'Clean Code: A Handbook of Agile Software Craftsmanship',
                    'author' => 'Robert C. Martin',
                    'genre' => 'Software Engineering',
                    'reason' => 'Essential reading for any software engineer looking to write readable, maintainable code.',
                ],
            ]);
        }

        // 2. If asking for book synopsis JSON
        if (str_contains($prompt, '"synopsis"') && str_contains($prompt, '"key_themes"')) {
            return json_encode([
                'synopsis' => 'An insightful overview of core concepts and principles. Explores practical techniques, foundational theory, and real-world implementation strategies.',
                'key_themes' => ['Foundational Theory', 'Practical Architecture', 'Best Practices'],
                'target_audience' => 'Students, researchers, and professional developers',
                'difficulty_level' => 'Intermediate',
            ]);
        }

        // 3. Conversational chat assistant
        $books = Book::limit(5)->pluck('title')->all();
        $bookList = ! empty($books) ? implode(', ', $books) : 'Computer Science and Literature';

        if (preg_match('/User:\s*(.*?)$/is', $prompt, $matches)) {
            $userQuestion = trim($matches[1]);
        } else {
            $userQuestion = $prompt;
        }

        return "Hello! I am your Antigravity Library Assistant. Regarding your inquiry about \"{$userQuestion}\": Our collection features titles such as {$bookList}. You can borrow available physical copies directly from our circulation desk for a standard period of 14 days, or explore barcode scanning to quickly check out books. How else can I assist your reading journey today?";
    }

    /**
     * Generate personalized book recommendations based on user history and preferences.
     *
     * @return array<string, mixed>
     */
    public function recommendBooks(User $user, ?string $preferences = null): array
    {
        $pastLoans = $user->loans()
            ->with('bookCopy.book.category')
            ->limit(10)
            ->get();

        $historyTitles = $pastLoans->map(function ($loan): string {
            $title = $loan->bookCopy?->book?->title ?? '';
            $category = $loan->bookCopy?->book?->category?->name ?? '';

            return "{$title} ({$category})";
        })->filter()->values()->all();

        $historyContext = ! empty($historyTitles)
            ? 'User previously borrowed: '.implode('; ', $historyTitles).'.'
            : 'User has no prior borrowing history.';

        $prefContext = $preferences ? "User interests/preferences: {$preferences}." : '';

        if (! empty($this->apiKey)) {
            $prompt = <<<PROMPT
You are a knowledgeable library AI recommender.
{$historyContext}
{$prefContext}

Recommend 3 to 5 books the user might enjoy.
Return strictly valid JSON array of objects with the following keys for each book:
[
  {
    "title": "Book Title",
    "author": "Author Name",
    "genre": "Genre",
    "reason": "Brief explanation why this fits the user"
  }
]
Do not wrap in markdown quotes if possible, output pure JSON.
PROMPT;

            $rawResponse = $this->generateText($prompt, ['temperature' => 0.5]);
            $parsed = $this->extractJsonArray($rawResponse);

            if (! empty($parsed)) {
                return [
                    'user_id' => $user->id,
                    'based_on_history' => ! empty($historyTitles),
                    'recommendations' => $parsed,
                ];
            }
        }

        // Smart database/catalog recommendations without needing an external API key
        $recommendations = $this->generateCatalogRecommendations($user, $preferences);

        return [
            'user_id' => $user->id,
            'based_on_history' => ! empty($historyTitles),
            'recommendations' => $recommendations,
        ];
    }

    /**
     * Generate smart database-driven recommendations based on user loans and catalog.
     *
     * @return array<int, array<string, string>>
     */
    public function generateCatalogRecommendations(User $user, ?string $preferences = null): array
    {
        $borrowedLoans = $user->loans()->with('bookCopy.book.category')->get();
        $borrowedBookIds = $borrowedLoans->pluck('bookCopy.book_id')->filter()->unique()->all();
        $borrowedCategoryIds = $borrowedLoans->pluck('bookCopy.book.category_id')->filter()->unique()->all();

        $query = Book::with('category')->whereNotIn('id', $borrowedBookIds);

        // 1. If user provided preferences, prioritize matching titles or categories
        if (! empty($preferences)) {
            $pref = strtolower(trim($preferences));
            $matchedBooks = (clone $query)->where(function ($q) use ($pref) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$pref}%"])
                    ->orWhereRaw('LOWER(authors) LIKE ?', ["%{$pref}%"])
                    ->orWhereHas('category', function ($cq) use ($pref) {
                        $cq->whereRaw('LOWER(name) LIKE ?', ["%{$pref}%"]);
                    });
            })->limit(5)->get();

            if ($matchedBooks->isNotEmpty()) {
                return $matchedBooks->map(function (Book $book) use ($preferences): array {
                    return [
                        'title' => $book->title,
                        'author' => $book->authors ?? 'Unknown Author',
                        'genre' => $book->category?->name ?? 'General',
                        'reason' => "Recommended based on your interest in '{$preferences}'.",
                    ];
                })->all();
            }
        }

        // 2. If user has borrowed books before, recommend from the same categories
        if (! empty($borrowedCategoryIds)) {
            $categoryMatches = (clone $query)
                ->whereIn('category_id', $borrowedCategoryIds)
                ->limit(4)
                ->get();

            if ($categoryMatches->isNotEmpty()) {
                return $categoryMatches->map(function (Book $book): array {
                    $categoryName = $book->category?->name ?? 'this genre';

                    return [
                        'title' => $book->title,
                        'author' => $book->authors ?? 'Unknown Author',
                        'genre' => $categoryName,
                        'reason' => "Recommended because you previously borrowed books in {$categoryName}.",
                    ];
                })->all();
            }
        }

        // 3. Fallback to catalog books (latest additions)
        $catalogBooks = (clone $query)->latest()->limit(3)->get();
        if ($catalogBooks->isNotEmpty()) {
            return $catalogBooks->map(function (Book $book): array {
                $categoryName = $book->category?->name ?? 'General';

                return [
                    'title' => $book->title,
                    'author' => $book->authors ?? 'Unknown Author',
                    'genre' => $categoryName,
                    'reason' => 'Popular selection from our library catalog.',
                ];
            })->all();
        }

        // 4. Default curated reading list if database catalog is empty
        return [
            [
                'title' => 'Design Patterns: Elements of Reusable Object-Oriented Software',
                'author' => 'Erich Gamma, Richard Helm, Ralph Johnson, John Vlissides',
                'genre' => 'Software Architecture',
                'reason' => 'A foundational work that teaches universal design patterns for building scalable software systems.',
            ],
            [
                'title' => 'The Pragmatic Programmer: Your Journey to Mastery',
                'author' => 'David Thomas, Andrew Hunt',
                'genre' => 'Programming',
                'reason' => 'Practical career and technical advice covering best practices from code structure to debugging.',
            ],
            [
                'title' => 'Clean Code: A Handbook of Agile Software Craftsmanship',
                'author' => 'Robert C. Martin',
                'genre' => 'Software Engineering',
                'reason' => 'Essential reading for any software engineer looking to write readable, maintainable code.',
            ],
        ];
    }

    /**
     * Generate an AI synopsis and breakdown for a book.
     *
     * @return array<string, mixed>
     */
    public function summarizeBook(Book $book): array
    {
        $categoryName = $book->category?->name ?? 'General Literature';
        $title = $book->title;
        $authors = $book->authors ?? 'Unknown Author';
        $description = trim((string) ($book->description ?? ''));

        if (! empty($this->apiKey)) {
            $descContext = $description !== '' ? $description : 'No description provided';
            $prompt = <<<PROMPT
You are an expert literary assistant.
Analyze this book:
Title: {$title}
Author(s): {$authors}
Category: {$categoryName}
Description: {$descContext}

Return strictly a valid JSON object with keys: synopsis, key_themes (array of 3-5 short strings), target_audience, difficulty_level ("Beginner", "Intermediate", or "Advanced").
Do not add any text before or after the JSON.
PROMPT;

            $rawResponse = $this->generateText($prompt, ['temperature' => 0.4]);
            $parsed = $this->extractJsonObject($rawResponse);

            if (! empty($parsed) && ! empty($parsed['synopsis'])) {
                return array_merge(['book_id' => $book->id, 'title' => $book->title], $parsed);
            }
        }

        $synopsis = $description !== ''
            ? "\"{$title}\" by {$authors} ({$categoryName}): {$description} This title is a key resource in the library's {$categoryName} collection, offering structured insights and practical perspectives for readers."
            : "\"{$title}\" by {$authors} is a featured title in the library's {$categoryName} collection. It provides a comprehensive exploration of core concepts, practical techniques, and real-world applications within {$categoryName}.";

        $themes = array_values(array_unique(array_filter([
            $categoryName,
            str_contains(strtolower($title.$description), 'algorithm') ? 'Algorithms & Problem Solving' : null,
            str_contains(strtolower($title.$description), 'design') ? 'Architecture & Design' : null,
            str_contains(strtolower($title.$description), 'code') ? 'Software Craftsmanship' : null,
            str_contains(strtolower($title.$description), 'intelligence') ? 'Artificial Intelligence' : null,
            str_contains(strtolower($title.$description), 'database') ? 'Data Management' : null,
            'Core Principles',
            'Practical Application',
        ])));

        return [
            'book_id' => $book->id,
            'title' => $book->title,
            'synopsis' => $synopsis,
            'key_themes' => array_slice($themes, 0, 4),
            'target_audience' => "Students, researchers, and readers interested in {$categoryName}",
            'difficulty_level' => 'Intermediate',
        ];
    }

    /**
     * Conversational library AI chat assistant.
     *
     * @param  array<int, array<string, string>>  $history
     */
    public function chat(string $userMessage, array $history = []): string
    {
        $availableCategories = Category::pluck('name')->implode(', ');
        $recentBooks = Book::latest()->limit(5)->pluck('title')->implode(', ');

        $systemContext = "You are the Antigravity Library AI Assistant. Help patrons discover books, find topics, and answer questions. The library carries categories like: {$availableCategories}. Recent catalog additions include: {$recentBooks}. Keep answers friendly, professional, and informative.";

        $conversationPrompt = "{$systemContext}\n\n";

        foreach ($history as $turn) {
            $role = ($turn['role'] ?? 'user') === 'assistant' ? 'Assistant' : 'User';
            $content = $turn['content'] ?? '';
            $conversationPrompt .= "{$role}: {$content}\n";
        }

        $conversationPrompt .= "User: {$userMessage}\nAssistant:";

        return $this->generateText($conversationPrompt, ['temperature' => 0.7]);
    }

    /**
     * Helper to safely extract a JSON array from AI output.
     *
     * @return array<int, mixed>
     */
    private function extractJsonArray(string $text): array
    {
        if (preg_match('/\[.*\]/s', $text, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * Helper to safely extract a JSON object from AI output.
     *
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $text): array
    {
        if (preg_match('/\{.*\}/s', $text, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
