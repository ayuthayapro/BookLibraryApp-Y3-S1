<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeminiService
{
    private const GATEWAY_DISABLED_CACHE_KEY = 'neon_ai_gateway_paid_plan_required';

    /**
     * Common English stop words ignored during keyword matching.
     *
     * @var array<int, string>
     */
    private const STOP_WORDS = [
        'a', 'an', 'the', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by',
        'is', 'are', 'was', 'were', 'be', 'been', 'being', 'do', 'does', 'did', 'have', 'has', 'had',
        'can', 'could', 'would', 'should', 'will', 'may', 'might', 'what', 'which', 'who', 'whom',
        'where', 'when', 'why', 'how', 'any', 'some', 'all', 'more', 'most', 'very', 'just', 'about',
        'me', 'my', 'mine', 'you', 'your', 'yours', 'we', 'our', 'i', 'it', 'its', 'that', 'this',
        'these', 'those', 'there', 'here', 'from', 'as', 'into', 'like', 'want', 'need', 'looking',
        'find', 'show', 'give', 'tell', 'list', 'please', 'book', 'books', 'library', 'read', 'reading',
        'good', 'best', 'great', 'nice', 'something', 'anything', 'one', 'ones', 'get', 'got', 'know',
        'still', 'right', 'now', 'today', 'left', 'available', 'availability', 'copy', 'copies',
        'recommend', 'recommended', 'recommendation', 'recommendations', 'suggest', 'suggestion',
        'compare', 'versus', 'vs', 'between', 'first', 'second', 'else', 'also', 'help', 'learn',
        'learning', 'beginner', 'beginners', 'advanced', 'intermediate', 'borrow', 'borrowed', 'loan',
        'loans', 'due', 'return', 'returned', 'overdue', 'favorite', 'favorites', 'favourite',
        'favourites', 'saved', 'history', 'popular', 'trending', 'top', 'category', 'categories',
        'genre', 'genres', 'topic', 'topics', 'author', 'authors', 'wrote', 'written', 'summary',
        'summarize', 'explain', 'detail', 'details', 'info', 'information', 'many', 'much', 'check',
        'out', 'carry', 'stock', 'they', 'them', 'their', 'zero', 'scratch', 'already', 'basic',
        'basics', 'start', 'starting', 'similar', 'rated', 'highest', 'rating', 'next', 'path',
        'order', 'step', 'level', 'really', 'enjoy', 'love', 'prefer', 'preferred', 'interested',
    ];

    /**
     * Short domain acronyms that should still be matched despite length <= 2.
     *
     * @var array<int, string>
     */
    private const SHORT_KEYWORDS = ['ai', 'ml', 'cs', 'db', 'ui', 'ux', 'go', 'c#', 'js', 'ts', 'py', 'hr'];

    /**
     * Keyword synonym expansions for smarter catalog matching.
     *
     * @var array<string, array<int, string>>
     */
    private const SYNONYMS = [
        'ai' => ['artificial intelligence', 'machine learning', 'russell', 'norvig'],
        'ml' => ['artificial intelligence', 'machine learning'],
        'db' => ['database', 'sql', 'silberschatz'],
        'database' => ['database', 'sql', 'dbms', 'data'],
        'databases' => ['database', 'sql', 'dbms', 'data'],
        'sql' => ['database', 'dbms', 'silberschatz'],
        'algo' => ['algorithm', 'algorithms', 'data structures', 'cormen', 'clrs'],
        'algorithms' => ['algorithm', 'algorithms', 'data structures', 'cormen', 'clrs'],
        'clrs' => ['introduction to algorithms', 'cormen'],
        'architecture' => ['design patterns', 'software engineering', 'clean code', 'agile'],
        'pattern' => ['design patterns', 'gang of four', 'gamma'],
        'patterns' => ['design patterns', 'gang of four', 'gamma'],
        'gof' => ['design patterns', 'gamma', 'helm'],
        'clean' => ['clean code', 'robert', 'martin', 'agile'],
        'agile' => ['clean code', 'software craftsmanship', 'software engineering'],
        'code' => ['clean code', 'software engineering', 'design patterns'],
        'coding' => ['clean code', 'software engineering', 'design patterns', 'algorithms'],
        'programming' => ['software engineering', 'clean code', 'design patterns', 'algorithms'],
        'software' => ['software engineering', 'clean code', 'design patterns'],
        'cs' => ['computer science', 'algorithms'],
        'math' => ['mathematics', 'algorithms'],
        'maths' => ['mathematics', 'algorithms'],
        'history' => ['history'],
        'fiction' => ['fiction', 'novel'],
        'novel' => ['fiction'],
        'science' => ['science', 'computer science', 'technology'],
    ];

    protected string $baseUrl;

    protected ?string $apiKey;

    protected string $model;

    protected ?string $gatewayBaseUrl;

    protected ?string $gatewayToken;

    protected string $gatewayModel;

    protected GoogleBooksService $googleBooksService;

    public function __construct(?GoogleBooksService $googleBooksService = null)
    {
        $this->baseUrl = (string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $this->apiKey = config('services.gemini.api_key');
        $this->model = (string) config('services.gemini.model', 'gemini-1.5-flash');
        $this->gatewayBaseUrl = config('services.neon_ai_gateway.base_url');
        $this->gatewayToken = config('services.neon_ai_gateway.token');
        $this->gatewayModel = (string) config('services.neon_ai_gateway.model', 'gpt-4o-mini');
        $this->googleBooksService = $googleBooksService ?? app(GoogleBooksService::class);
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

    protected function hasLiveAiProvider(): bool
    {
        return $this->canUseGateway() || ! empty($this->apiKey);
    }

    protected function canUseGateway(): bool
    {
        if (empty($this->gatewayBaseUrl) || empty($this->gatewayToken)) {
            return false;
        }

        return ! Cache::get(self::GATEWAY_DISABLED_CACHE_KEY, false);
    }

    /**
     * Send a raw prompt to Neon AI Gateway (if configured) or Google Gemini API.
     *
     * @param  array<string, mixed>  $options
     */
    public function generateText(string $prompt, array $options = []): string
    {
        $result = $this->generateWithMessages(
            systemPrompt: (string) ($options['system'] ?? ''),
            messages: [['role' => 'user', 'content' => $prompt]],
            options: $options,
        );

        if ($result !== null) {
            return $result['text'];
        }

        return $this->smartFallback($prompt);
    }

    /**
     * Send structured system + conversation messages to Neon AI Gateway or Google Gemini.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return array{text: string, provider: string}|null
     */
    protected function generateWithMessages(string $systemPrompt, array $messages, array $options = []): ?array
    {
        $temperature = (float) ($options['temperature'] ?? 0.55);
        $maxTokens = (int) ($options['max_tokens'] ?? 1024);

        if ($this->canUseGateway()) {
            try {
                $gatewayMessages = [];
                if ($systemPrompt !== '') {
                    $gatewayMessages[] = ['role' => 'system', 'content' => $systemPrompt];
                }

                foreach ($messages as $turn) {
                    $role = ($turn['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
                    $content = trim((string) ($turn['content'] ?? ''));
                    if ($content !== '') {
                        $gatewayMessages[] = ['role' => $role, 'content' => $content];
                    }
                }

                $response = Http::timeout(15)
                    ->withToken($this->gatewayToken)
                    ->post(rtrim((string) $this->gatewayBaseUrl, '/').'/v1/chat/completions', [
                        'model' => $options['model'] ?? $this->gatewayModel,
                        'messages' => $gatewayMessages,
                        'temperature' => $temperature,
                        'max_tokens' => $maxTokens,
                    ]);

                if ($response->successful()) {
                    $content = trim((string) $response->json('choices.0.message.content', ''));
                    if ($content !== '') {
                        return [
                            'text' => $content,
                            'provider' => 'neon_ai_gateway',
                        ];
                    }
                } elseif (
                    $response->status() === 403
                    && str_contains($response->body(), 'paid_plan_required')
                ) {
                    Cache::put(self::GATEWAY_DISABLED_CACHE_KEY, true, now()->addMinutes(10));
                }
            } catch (\Throwable) {
                // Fall through to Gemini / real-book catalog engine
            }
        }

        if (! empty($this->apiKey)) {
            try {
                $contents = [];
                foreach ($messages as $turn) {
                    $role = ($turn['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
                    $content = trim((string) ($turn['content'] ?? ''));
                    if ($content !== '') {
                        $contents[] = [
                            'role' => $role,
                            'parts' => [['text' => $content]],
                        ];
                    }
                }

                $payload = [
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => $temperature,
                        'maxOutputTokens' => $maxTokens,
                    ],
                ];

                if ($systemPrompt !== '') {
                    $payload['systemInstruction'] = [
                        'parts' => [['text' => $systemPrompt]],
                    ];
                }

                $response = Http::withoutVerifying()
                    ->timeout(15)
                    ->post("{$this->baseUrl}/models/{$this->model}:generateContent?key={$this->apiKey}", $payload);

                if ($response->successful()) {
                    $candidates = $response->json('candidates', []);
                    $text = trim((string) ($candidates[0]['content']['parts'][0]['text'] ?? ''));
                    if ($text !== '') {
                        return [
                            'text' => $text,
                            'provider' => 'gemini',
                        ];
                    }
                }
            } catch (\Throwable) {
                // Fall back to real-book catalog engine
            }
        }

        return null;
    }

    /**
     * Fallback response generator for raw prompts when no external LLM is available.
     */
    protected function smartFallback(string $prompt): string
    {
        if (str_contains($prompt, 'JSON array of objects with the following keys for each book')) {
            $books = $this->googleBooksService->searchRealBooks('software engineering', 3)['items'];

            return (string) json_encode(array_map(fn (array $b): array => [
                'title' => $b['title'],
                'author' => $b['authors'] ?: 'Unknown Author',
                'genre' => $b['categories'][0] ?? 'General',
                'reason' => 'Verified book matching software engineering.',
            ], $books));
        }

        if (str_contains($prompt, '"synopsis"') && str_contains($prompt, '"key_themes"')) {
            return (string) json_encode([
                'synopsis' => 'Detailed synopsis is temporarily unavailable while the live AI provider is offline.',
                'key_themes' => ['Core Concepts', 'Practical Application'],
                'target_audience' => 'Students and readers exploring this subject',
                'difficulty_level' => 'Intermediate',
            ]);
        }

        if (preg_match('/User:\s*(.*?)(?:\nAssistant:)?$/is', $prompt, $matches)) {
            $userQuestion = trim($matches[1]);
        } else {
            $userQuestion = $prompt;
        }

        return $this->chat($userQuestion);
    }

    /**
     * Generate personalized, real-book-verified recommendations based on user profile, history, and feedback.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function recommendBooks(User $user, ?string $preferences = null, array $context = []): array
    {
        $limit = min(max((int) ($context['limit'] ?? 6), 1), 15);
        $offset = max((int) ($context['offset'] ?? 0), 0);
        $profile = $this->normalizeUserProfile($user, $preferences, $context);
        $hasHistory = ! empty($profile['history_titles']) || ! empty($profile['favorite_titles']) || ! empty($profile['liked_titles']);

        if ($this->hasLiveAiProvider()) {
            $catalogSnapshot = $this->loadBooksWithCounts()
                ->map(fn (Book $book): string => sprintf(
                    '- "%s" by %s | Category: %s | Copies available: %d/%d',
                    $book->title,
                    $book->authors ?? 'Unknown',
                    $book->category?->name ?? 'General',
                    (int) $book->available_copies_count,
                    (int) $book->book_copies_count,
                ))
                ->implode("\n");

            $systemPrompt = 'You are an expert librarian and book recommender. Recommend ONLY real, published books — never invent titles or authors. Exclude any books in the user\'s already-read, disliked, not-interested, or exclude lists. Respect requested difficulty level and multi-topic interests. Return pure valid JSON only.';

            $userPrompt = $this->buildRecommendationPrompt($profile, $catalogSnapshot, $limit);

            $aiResult = $this->generateWithMessages(
                systemPrompt: $systemPrompt,
                messages: [['role' => 'user', 'content' => $userPrompt]],
                options: ['temperature' => 0.45, 'max_tokens' => 1100],
            );

            if ($aiResult !== null) {
                $parsed = $this->extractJsonArray($aiResult['text']);
                if (! empty($parsed)) {
                    $verified = $this->verifyAndEnrichRecommendations($parsed, $profile);
                    if (! empty($verified)) {
                        $slice = array_slice($verified, $offset, $limit);

                        return [
                            'user_id' => $user->id,
                            'based_on_history' => $hasHistory,
                            'mode' => 'live_ai',
                            'total' => count($verified),
                            'offset' => $offset,
                            'has_more' => ($offset + count($slice)) < count($verified),
                            'recommendations' => $slice,
                        ];
                    }
                }
            }
        }

        $allRecommendations = $this->generateVerifiedRecommendations($user, $preferences, $profile);
        $slice = array_slice($allRecommendations, $offset, $limit);

        return [
            'user_id' => $user->id,
            'based_on_history' => $hasHistory,
            'mode' => 'smart_catalog',
            'total' => count($allRecommendations),
            'offset' => $offset,
            'has_more' => ($offset + count($slice)) < count($allRecommendations),
            'recommendations' => $slice,
        ];
    }

    /**
     * Backwards-compatible catalog recommendations helper.
     *
     * @return array<int, array<string, mixed>>
     */
    public function generateCatalogRecommendations(User $user, ?string $preferences = null): array
    {
        $profile = $this->normalizeUserProfile($user, $preferences, []);

        return $this->generateVerifiedRecommendations($user, $preferences, $profile);
    }

    /**
     * Build ranked, deduplicated, verified recommendations combining the local catalog
     * and live external book API results (Open Library / Google Books).
     *
     * @param  array<string, mixed>  $profile
     * @return array<int, array<string, mixed>>
     */
    protected function generateVerifiedRecommendations(User $user, ?string $preferences, array $profile): array
    {
        $allBooks = $this->loadBooksWithCounts();
        $prefText = trim((string) ($preferences ?? $profile['learning_goal'] ?? ''));
        $targetDifficulty = $profile['difficulty'] ?? $this->detectDifficultyFromQuery($prefText);
        $wantsLearningOrder = $this->wantsLearningOrder($prefText);
        $subTopics = $this->extractMultiTopics($prefText);

        $excludedKeys = $this->buildExcludedTitleKeys($profile);
        $candidates = [];

        // 1. Score local catalog books
        $keywords = $this->extractKeywords($prefText);
        $expanded = $this->expandKeywords($keywords);
        $prefLower = strtolower($prefText);

        foreach ($allBooks as $book) {
            $normKey = $this->normalizeBookTitle($book->title);
            if (isset($excludedKeys[$normKey])) {
                continue;
            }

            $categoryName = $book->category?->name ?? 'General';
            $combined = strtolower("{$book->title} {$book->description} {$categoryName}");
            $difficulty = $this->inferDifficulty($combined);
            $score = 0;
            $reasons = [];

            $keywordScore = (! empty($keywords) || $prefLower !== '')
                ? $this->scoreBookAgainstQuery($book, $prefLower, $keywords, $expanded)
                : 0;
            if ($keywordScore > 0) {
                $score += $keywordScore * 5;
                $reasons[] = "Matches your interest in **{$prefText}**";
            }

            foreach ($profile['favorite_genres'] as $favGenre) {
                if ($favGenre !== '' && str_contains(strtolower($categoryName.' '.$combined), strtolower($favGenre))) {
                    $score += 12;
                    $reasons[] = "Aligned with your favorite genre ({$favGenre})";
                    break;
                }
            }

            foreach ($profile['preferred_authors'] as $favAuthor) {
                if ($favAuthor !== '' && str_contains(strtolower((string) $book->authors), strtolower($favAuthor))) {
                    $score += 18;
                    $reasons[] = "By one of your preferred authors ({$favAuthor})";
                    break;
                }
            }

            if (in_array($book->category_id, $profile['borrowed_category_ids'], true)) {
                $score += 10;
                $reasons[] = "Similar to books you borrowed in {$categoryName}";
            }

            if ($targetDifficulty !== null) {
                if (strtolower($difficulty) === strtolower($targetDifficulty)) {
                    $score += 12;
                    $reasons[] = "Fits your {$targetDifficulty} reading level";
                } elseif (strtolower($targetDifficulty) === 'intermediate' && strtolower($difficulty) === 'beginner') {
                    $score -= 6;
                } elseif (strtolower($targetDifficulty) === 'beginner' && strtolower($difficulty) === 'advanced') {
                    $score -= 10;
                }
            }

            $available = (int) $book->available_copies_count;
            $total = (int) $book->book_copies_count;
            if ($available > 0) {
                $score += 8;
            }

            $score += min((int) ($book->loans_count ?? 0), 6);

            if (empty($reasons) && $keywordScore === 0 && ! empty($keywords)) {
                // Skip unrelated local catalog books when user asked for a specific topic
                continue;
            }

            if (empty($reasons)) {
                $reasons[] = "Popular {$categoryName} title in our library";
            }

            $availabilityNote = $available > 0
                ? "{$available}/{$total} copies available now."
                : ($total > 0 ? 'Currently all copies are checked out.' : 'In our library catalog.');

            $candidates[] = [
                'book_id' => $book->id,
                'google_book_id' => $book->google_book_id,
                'title' => $book->title,
                'author' => $book->authors ?? 'Unknown Author',
                'genre' => $categoryName,
                'description' => $this->shortenDescription($book->description),
                'isbn' => $book->isbn,
                'cover_url' => null,
                'difficulty_level' => $difficulty,
                'rating' => null,
                'ratings_count' => null,
                'reason' => implode(' · ', array_slice(array_unique($reasons), 0, 2)).". {$availabilityNote}",
                'in_catalog' => true,
                'available_copies' => $available,
                'total_copies' => $total,
                'relevance_score' => $score,
                'learning_rank' => $this->difficultyRank($difficulty),
            ];
        }

        // 2. Fetch real external verified books from Open Library / Google Books
        // whenever we have a topic, multi-interest request, or need more variety.
        $queries = $this->buildExternalSearchQueries($prefText, $subTopics, $targetDifficulty, $profile);
        $externalAdded = [];

        foreach ($queries as $q) {
            $perQuery = count($queries) > 1 ? 6 : 10;
            $realResults = $this->googleBooksService->searchRealBooks($q['query'], $perQuery);

            foreach ($realResults['items'] as $vol) {
                $title = trim((string) ($vol['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $normKey = $this->normalizeBookTitle($title);
                if (isset($excludedKeys[$normKey]) || isset($externalAdded[$normKey])) {
                    continue;
                }

                // Skip if already present from local catalog
                if ($this->arrayContainsNormalizedTitle($candidates, $normKey)) {
                    continue;
                }

                $authors = trim((string) ($vol['authors'] ?? 'Unknown Author'));
                $genre = (string) ($vol['categories'][0] ?? $q['label']);
                $desc = trim((string) ($vol['description'] ?? ''));
                $combined = strtolower("{$title} {$desc} ".implode(' ', $vol['categories'] ?? []));
                $difficulty = $this->inferDifficulty($combined);
                $rating = isset($vol['rating']) && is_numeric($vol['rating']) ? (float) $vol['rating'] : null;
                $ratingsCount = isset($vol['ratings_count']) && is_numeric($vol['ratings_count']) ? (int) $vol['ratings_count'] : null;

                $score = 18;
                $reasons = [];

                $qKeywords = $this->extractKeywords($q['topic']);
                foreach ($qKeywords as $kw) {
                    if (str_contains(strtolower($title), $kw)) {
                        $score += 10;
                    }
                    if (str_contains($combined, $kw)) {
                        $score += 5;
                    }
                }

                $reasons[] = "Verified match for **{$q['label']}**";

                // Multi-interest bonus: matches BOTH topics (e.g. business AND psychology)
                if (count($subTopics) >= 2) {
                    $matchedTopicCount = 0;
                    foreach ($subTopics as $st) {
                        if (str_contains($combined, strtolower($st))) {
                            $matchedTopicCount++;
                        }
                    }
                    if ($matchedTopicCount >= 2) {
                        $score += 22;
                        $reasons = ['Covers both '.implode(' & ', array_slice($subTopics, 0, 2))];
                    }
                }

                if ($targetDifficulty !== null) {
                    if (strtolower($difficulty) === strtolower($targetDifficulty)) {
                        $score += 14;
                        $reasons[] = "Suited for {$targetDifficulty} level";
                    } elseif (strtolower($targetDifficulty) === 'intermediate' && strtolower($difficulty) === 'beginner') {
                        $score -= 8;
                    } elseif (strtolower($targetDifficulty) === 'beginner' && strtolower($difficulty) === 'advanced') {
                        $score -= 10;
                    }
                }

                foreach ($profile['preferred_authors'] as $favAuthor) {
                    if ($favAuthor !== '' && str_contains(strtolower($authors), strtolower($favAuthor))) {
                        $score += 18;
                        $reasons[] = "By preferred author {$favAuthor}";
                        break;
                    }
                }

                if ($rating !== null) {
                    $score += (int) round($rating * 2.5);
                }

                if (strtolower($authors) === 'unknown author' || $authors === '') {
                    $score -= 12;
                }

                if (strlen($title) <= 10 && ! str_contains(strtolower($title), ' ')) {
                    $score -= 8;
                }

                if (! empty($vol['thumbnail'])) {
                    $score += 3;
                }

                $externalAdded[$normKey] = true;

                $candidates[] = [
                    'book_id' => null,
                    'google_book_id' => $vol['google_book_id'] ?? null,
                    'title' => $title,
                    'author' => $authors !== '' ? $authors : 'Unknown Author',
                    'genre' => $genre,
                    'description' => $this->shortenDescription($desc),
                    'isbn' => $vol['isbn'] ?? null,
                    'cover_url' => $vol['thumbnail'] ?? null,
                    'difficulty_level' => $difficulty,
                    'rating' => $rating,
                    'ratings_count' => $ratingsCount,
                    'reason' => implode(' · ', array_slice(array_unique($reasons), 0, 2)).' (External catalog — verified via book API).',
                    'in_catalog' => false,
                    'available_copies' => 0,
                    'total_copies' => 0,
                    'relevance_score' => $score,
                    'learning_rank' => $this->difficultyRank($difficulty),
                ];
            }
        }

        // Deduplicate by ISBN and normalized title
        $deduped = $this->deduplicateRecommendations($candidates);

        // Sort: learning path orders Beginner → Intermediate → Advanced while respecting relevance
        if ($wantsLearningOrder) {
            usort($deduped, function (array $a, array $b): int {
                $rankCmp = ($a['learning_rank'] ?? 2) <=> ($b['learning_rank'] ?? 2);

                return $rankCmp !== 0 ? $rankCmp : (($b['relevance_score'] ?? 0) <=> ($a['relevance_score'] ?? 0));
            });

            foreach ($deduped as $idx => &$item) {
                $item['learning_order'] = $idx + 1;
                unset($item['learning_rank']);
            }
            unset($item);
        } else {
            usort($deduped, fn (array $a, array $b): int => ($b['relevance_score'] ?? 0) <=> ($a['relevance_score'] ?? 0));
            foreach ($deduped as &$item) {
                unset($item['learning_rank']);
            }
            unset($item);
        }

        return array_slice($deduped, 0, 12);
    }

    /**
     * Build targeted external search queries from user preferences, multi-interests, difficulty, and history.
     *
     * @param  array<int, string>  $subTopics
     * @param  array<string, mixed>  $profile
     * @return array<int, array{query: string, topic: string, label: string}>
     */
    protected function buildExternalSearchQueries(
        string $prefText,
        array $subTopics,
        ?string $targetDifficulty,
        array $profile,
    ): array {
        $queries = [];

        if (count($subTopics) >= 2) {
            $combinedTopic = implode(' ', array_slice($subTopics, 0, 2));
            $queries[] = [
                'query' => $combinedTopic,
                'topic' => $combinedTopic,
                'label' => implode(' & ', array_slice($subTopics, 0, 2)),
            ];
            foreach (array_slice($subTopics, 0, 2) as $topic) {
                $q = $targetDifficulty ? "{$topic} {$targetDifficulty}" : $topic;
                $queries[] = ['query' => $q, 'topic' => $topic, 'label' => ucfirst($topic)];
            }

            return $queries;
        }

        if ($prefText !== '') {
            $keywords = $this->extractKeywords($prefText);
            $coreTopic = ! empty($keywords) ? implode(' ', array_slice($keywords, 0, 4)) : $prefText;
            $levelHint = match (strtolower((string) $targetDifficulty)) {
                'beginner' => 'beginners',
                'intermediate' => 'intermediate',
                'advanced' => 'advanced',
                default => '',
            };
            $queries[] = [
                'query' => trim("{$coreTopic} {$levelHint}"),
                'topic' => $coreTopic,
                'label' => ucwords($coreTopic),
            ];

            return $queries;
        }

        if (! empty($profile['favorite_genres'])) {
            foreach (array_slice($profile['favorite_genres'], 0, 2) as $genre) {
                $queries[] = ['query' => $genre, 'topic' => $genre, 'label' => $genre];
            }
        } elseif (! empty($profile['preferred_authors'])) {
            $author = $profile['preferred_authors'][0];
            $queries[] = ['query' => $author, 'topic' => $author, 'label' => $author];
        } else {
            $borrowedGenres = Category::whereIn('id', $profile['borrowed_category_ids'])->pluck('name')->all();
            if (! empty($borrowedGenres)) {
                $topic = $borrowedGenres[0];
                $queries[] = ['query' => $topic, 'topic' => $topic, 'label' => $topic];
            }
        }

        return $queries;
    }

    /**
     * Generate an AI synopsis and thematic breakdown for a book.
     *
     * @return array<string, mixed>
     */
    public function summarizeBook(Book $book): array
    {
        $book->loadMissing('category');
        $book->loadCount(['bookCopies', 'availableCopies', 'loans']);

        $categoryName = $book->category?->name ?? 'General Literature';
        $title = $book->title;
        $authors = $book->authors ?? 'Unknown Author';
        $description = trim((string) ($book->description ?? ''));
        $availableCopies = (int) $book->available_copies_count;
        $totalCopies = (int) $book->book_copies_count;

        if ($this->hasLiveAiProvider()) {
            $descContext = $description !== '' ? $description : 'No description provided';
            $systemPrompt = 'You are an expert literary and academic librarian. Output strictly valid JSON only.';
            $userPrompt = <<<PROMPT
Analyze this book:
Title: {$title}
Author(s): {$authors}
Category: {$categoryName}
Description: {$descContext}

Return strictly a valid JSON object with keys: synopsis, key_themes (array of 3-5 short strings), target_audience, difficulty_level ("Beginner", "Intermediate", or "Advanced").
Do not add any text before or after the JSON.
PROMPT;

            $aiResult = $this->generateWithMessages(
                systemPrompt: $systemPrompt,
                messages: [['role' => 'user', 'content' => $userPrompt]],
                options: ['temperature' => 0.4],
            );

            if ($aiResult !== null) {
                $parsed = $this->extractJsonObject($aiResult['text']);
                if (! empty($parsed) && ! empty($parsed['synopsis'])) {
                    return array_merge([
                        'book_id' => $book->id,
                        'title' => $book->title,
                        'mode' => 'live_ai',
                    ], $parsed);
                }
            }
        }

        $combined = strtolower("{$title} {$description} {$categoryName}");
        $availabilityNote = $totalCopies > 0
            ? " ({$availableCopies} of {$totalCopies} physical ".($totalCopies === 1 ? 'copy is' : 'copies are').' currently available to borrow.)'
            : '';

        if ($description !== '') {
            $synopsis = "{$description} Written by {$authors} in the {$categoryName} collection, this title is a practical resource for readers looking to strengthen their understanding of {$categoryName}.{$availabilityNote}";
        } else {
            $synopsis = "\"{$title}\" by {$authors} is a featured title in the library's {$categoryName} collection. It covers core principles, structured techniques, and real-world applications within {$categoryName}.{$availabilityNote}";
        }

        $themes = $this->inferThemesFromText($combined, $categoryName);
        $difficulty = $this->inferDifficulty($combined);
        $audience = $this->inferTargetAudience($combined, $categoryName, $difficulty);

        return [
            'book_id' => $book->id,
            'title' => $book->title,
            'synopsis' => $synopsis,
            'key_themes' => $themes,
            'target_audience' => $audience,
            'difficulty_level' => $difficulty,
            'mode' => 'smart_catalog',
        ];
    }

    /**
     * Conversational library AI chat assistant (string return for backwards compatibility).
     *
     * @param  array<int, array<string, string>>  $history
     */
    public function chat(string $userMessage, array $history = [], ?User $user = null): string
    {
        return $this->chatWithContext($userMessage, $history, $user)['reply'];
    }

    /**
     * Conversational library AI chat assistant returning structured Markdown reply and rich book cards.
     *
     * @param  array<int, array<string, string>>  $history
     * @param  array<string, mixed>  $extraContext
     * @return array{
     *     reply: string,
     *     mode: string,
     *     provider: string,
     *     suggestions: array<int, string>,
     *     matched_books: array<int, array<string, mixed>>
     * }
     */
    public function chatWithContext(string $userMessage, array $history = [], ?User $user = null, array $extraContext = []): array
    {
        $cleanMessage = trim($userMessage);
        $allBooks = $this->loadBooksWithCounts();
        $categories = Category::withCount('books')->orderBy('name')->get();
        $matchedBooks = $this->findRelevantBooks($cleanMessage, $history, $allBooks);
        $profile = $user ? $this->normalizeUserProfile($user, $cleanMessage, $extraContext) : null;

        $systemPrompt = $this->buildChatSystemPrompt($cleanMessage, $allBooks, $categories, $matchedBooks, $user, $profile);

        $messages = [];
        foreach (array_slice($history, -14) as $turn) {
            $role = ($turn['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $cleanMessage];

        $aiResult = $this->generateWithMessages(
            systemPrompt: $systemPrompt,
            messages: $messages,
            options: ['temperature' => 0.5, 'max_tokens' => 1100],
        );

        if ($aiResult !== null) {
            return [
                'reply' => $aiResult['text'],
                'mode' => 'live_ai',
                'provider' => $aiResult['provider'],
                'suggestions' => $this->buildContextualSuggestions($cleanMessage, $matchedBooks, $user),
                'matched_books' => $this->formatMatchedBooks($matchedBooks),
            ];
        }

        return $this->smartChatFallback($cleanMessage, $history, $allBooks, $categories, $matchedBooks, $user, $profile);
    }

    /**
     * Build a richly grounded system prompt with Markdown formatting guidelines.
     *
     * @param  Collection<int, Book>  $allBooks
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Book>  $matchedBooks
     * @param  array<string, mixed>|null  $profile
     */
    protected function buildChatSystemPrompt(
        string $userMessage,
        Collection $allBooks,
        Collection $categories,
        Collection $matchedBooks,
        ?User $user,
        ?array $profile,
    ): string {
        $totalBooks = $allBooks->count();
        $totalCopies = (int) $allBooks->sum('book_copies_count');
        $availableCopies = (int) $allBooks->sum('available_copies_count');
        $activeLoansCount = max(0, $totalCopies - $availableCopies);

        $categoryList = $categories
            ->map(fn (Category $c): string => "{$c->name} ({$c->books_count})")
            ->implode(', ');

        $catalogLines = $allBooks
            ->take(25)
            ->map(fn (Book $b): string => sprintf(
                '- [ID %d] "%s" by %s | Category: %s | ISBN: %s | Available: %d/%d copies | Loans: %d%s',
                $b->id,
                $b->title,
                $b->authors ?? 'Unknown',
                $b->category?->name ?? 'General',
                $b->isbn ?? 'N/A',
                (int) $b->available_copies_count,
                (int) $b->book_copies_count,
                (int) ($b->loans_count ?? 0),
                $b->description ? ' | Summary: '.mb_substr(trim((string) $b->description), 0, 140) : '',
            ))
            ->implode("\n");

        $userContext = $this->buildUserContextString($user, $profile);
        $staffContext = $this->buildStaffContextString($user);
        $matchedTitles = $matchedBooks->pluck('title')->implode(', ');
        $today = now()->toDateString();

        return <<<PROMPT
You are the Antigravity Library AI Assistant — a knowledgeable, friendly, mobile-first reading advisor who knows the exact live inventory and circulation state.

Today's date: {$today}
Library policies:
- Standard loan period: 14 days.
- Members can check out physical copies via barcode scanning or the circulation desk.
- Staff/admins can import new titles from Google Books and manage inventory/copies.

Live library stats:
- Total titles: {$totalBooks}
- Physical copies: {$totalCopies} ({$availableCopies} available right now, {$activeLoansCount} currently checked out)
- Categories (book count): {$categoryList}

Catalog snapshot:
{$catalogLines}

Books matching this conversation: {$matchedTitles}

{$userContext}
{$staffContext}

Formatting rules (CRITICAL for mobile readability):
- Use short `### Headings` to organize sections cleanly.
- Use **bold** for book titles and key takeaways.
- Use numbered lists (`1. `, `2. `) for learning paths or rankings, and bullets (`- `) for details.
- Use compact Markdown tables (`| Book | Level | Status |`) when comparing books or ranking multiple items.
- Use a single blockquote (`> Tip: ...`) to highlight the single most helpful recommendation or takeaway.
- Keep paragraphs short (1–2 sentences) with blank lines between sections.

Accuracy rules:
1. Never invent book titles, authors, ratings, availability, or due dates.
2. Clearly distinguish books **in our library catalog** (with exact copy counts) from external published titles.
3. Respect the user's difficulty level, favorite genres, preferred authors, already-read, and disliked/not-interested feedback.
4. Resolve follow-ups ("which is best for beginners?", "compare them", "tell me more about #2") directly from conversation history.
5. If a request is ambiguous (e.g. "recommend a book"), offer helpful picks AND ask one concise clarifying question.
6. Current query: "{$userMessage}"
PROMPT;
    }

    /**
     * Format authenticated user's personal library & preference context for LLM grounding.
     *
     * @param  array<string, mixed>|null  $profile
     */
    protected function buildUserContextString(?User $user, ?array $profile): string
    {
        if (! $user) {
            return 'User: Guest / unauthenticated patron.';
        }

        $roles = $user->roles->pluck('name')->implode(', ') ?: 'member';
        $activeLoans = $user->loans()
            ->with('bookCopy.book')
            ->whereNull('returned_at')
            ->orderBy('due_at')
            ->get();

        $loanLines = $activeLoans->isEmpty()
            ? 'None'
            : $activeLoans->map(function (Loan $loan): string {
                $title = $loan->bookCopy?->book?->title ?? 'Unknown';
                $barcode = $loan->bookCopy?->barcode ?? 'N/A';
                $due = $loan->due_at?->format('Y-m-d') ?? 'N/A';
                $isOverdue = $loan->due_at !== null && $loan->due_at->isPast();

                return sprintf(
                    '  - "%s" (barcode %s), due %s%s',
                    $title,
                    $barcode,
                    $due,
                    $isOverdue ? ' [OVERDUE]' : ''
                );
            })->implode("\n");

        $extra = '';
        if ($profile !== null) {
            if (! empty($profile['difficulty'])) {
                $extra .= "\nPreferred difficulty: {$profile['difficulty']}";
            }
            if (! empty($profile['favorite_genres'])) {
                $extra .= "\nFavorite genres: ".implode(', ', $profile['favorite_genres']);
            }
            if (! empty($profile['preferred_authors'])) {
                $extra .= "\nPreferred authors: ".implode(', ', $profile['preferred_authors']);
            }
            if (! empty($profile['disliked_titles'])) {
                $extra .= "\nAvoid (disliked/not interested): ".implode(', ', $profile['disliked_titles']);
            }
            if (! empty($profile['already_read_titles'])) {
                $extra .= "\nAlready read: ".implode(', ', $profile['already_read_titles']);
            }
        }

        return "Current user: {$user->name} (role: {$roles})\n"
            ."Active loans ({$activeLoans->count()}):\n{$loanLines}{$extra}";
    }

    /**
     * Format staff/admin operational stats ONLY for authorized staff accounts.
     */
    protected function buildStaffContextString(?User $user): string
    {
        if (! $user || (! $user->isAdmin() && ! $user->isLibrarian())) {
            return '';
        }

        $overdueCount = Loan::query()
            ->whereNull('returned_at')
            ->where('due_at', '<', now()->toDateString())
            ->count();

        $totalUsers = User::count();
        $totalActiveLoans = Loan::whereNull('returned_at')->count();

        return "\nStaff overview (authorized):\n"
            ."- Total registered users: {$totalUsers}\n"
            ."- Total active loans across library: {$totalActiveLoans}\n"
            ."- Overdue loans across library: {$overdueCount}";
    }

    /**
     * Real-book-verified conversational engine used when no live LLM is reachable.
     *
     * @param  array<int, array<string, string>>  $history
     * @param  Collection<int, Book>  $allBooks
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Book>  $matchedBooks
     * @param  array<string, mixed>|null  $profile
     * @return array{
     *     reply: string,
     *     mode: string,
     *     provider: string,
     *     suggestions: array<int, string>,
     *     matched_books: array<int, array<string, mixed>>
     * }
     */
    protected function smartChatFallback(
        string $message,
        array $history,
        Collection $allBooks,
        Collection $categories,
        Collection $matchedBooks,
        ?User $user,
        ?array $profile,
    ): array {
        $lower = strtolower($message);
        $isStaff = $user !== null && ($user->isAdmin() || $user->isLibrarian());
        $intent = $this->detectIntent($lower, $matchedBooks, $isStaff, $history);

        $cardPayloads = [];
        if ($intent === 'recommend' || $intent === 'similar') {
            $recs = $user
                ? $this->generateVerifiedRecommendations($user, $message, $profile ?? $this->normalizeUserProfile($user, $message, []))
                : [];
            $recs = array_slice($recs, 0, 5);
            $reply = $this->formatRecommendationsChatReply($message, $recs, $user);
            $cardPayloads = $this->recommendationsToChatCards($recs);
        } elseif ($intent === 'followup_previous') {
            $analysis = $this->handleFollowUpPreviousIntent($lower, $history, $allBooks);
            $reply = $analysis['reply'];
            $cardPayloads = $analysis['cards'];
        } else {
            $reply = match ($intent) {
                'greeting' => $this->handleGreetingIntent($allBooks, $user),
                'my_loans' => $this->handleMyLoansIntent($user, $lower),
                'my_favorites' => $this->handleMyFavoritesIntent($user, $allBooks),
                'staff_overdue' => $this->handleStaffOverdueIntent($user),
                'library_stats' => $this->handleLibraryStatsIntent($allBooks, $categories, $isStaff),
                'available_now' => $this->handleAvailableNowIntent($allBooks),
                'popular' => $this->handlePopularIntent($allBooks),
                'categories' => $this->handleCategoriesIntent($categories, $allBooks),
                'compare' => $this->handleCompareIntent($matchedBooks),
                'policy' => $this->handlePolicyIntent($lower),
                'book_detail' => $this->handleBookDetailIntent($matchedBooks, $lower),
                default => $this->handleGeneralSearchIntent($message, $allBooks, $categories, $matchedBooks, $user, $profile, $cardPayloads),
            };

            if (empty($cardPayloads)) {
                $outputBooks = match ($intent) {
                    'available_now' => $allBooks->filter(fn (Book $b): bool => (int) $b->available_copies_count > 0)->take(4)->values(),
                    'popular' => $allBooks->sortByDesc('loans_count')->take(3)->values(),
                    'book_detail', 'compare' => $matchedBooks->take(3)->values(),
                    'my_favorites' => $this->resolveUserFavoriteBooks($user, $allBooks)->take(4)->values(),
                    'my_loans' => $this->resolveUserLoanBooks($user, $allBooks)->take(4)->values(),
                    default => $matchedBooks->take(3)->values(),
                };
                $cardPayloads = $this->formatMatchedBooks($outputBooks);
            }
        }

        return [
            'reply' => $reply,
            'mode' => 'smart_catalog',
            'provider' => 'local_catalog',
            'suggestions' => $this->buildContextualSuggestions($message, $matchedBooks, $user, $intent),
            'matched_books' => $cardPayloads,
        ];
    }

    /**
     * Detect the user's primary intent from their natural-language message and chat history.
     *
     * @param  Collection<int, Book>  $matchedBooks
     * @param  array<int, array<string, string>>  $history
     */
    protected function detectIntent(string $lower, Collection $matchedBooks, bool $isStaff, array $history): string
    {
        if (preg_match('/^\s*(hi|hello|hey|good morning|good afternoon|good evening|help|what can you do|menu|who are you)\b/i', $lower) === 1
            && strlen($lower) <= 45) {
            return 'greeting';
        }

        if (preg_match('/\b(my loans?|my books?|what have i borrowed|what did i borrow|when .* due|due date|my due|borrowed books|checked out by me|do i have .* overdue|my overdue)\b/i', $lower) === 1) {
            return 'my_loans';
        }

        if (preg_match('/\b(my favorit|my favourit|saved books?|wishlist|bookmarks?)\b/i', $lower) === 1) {
            return 'my_favorites';
        }

        if ($isStaff && preg_match('/\b(overdue|late loans?|past due|who .* overdue)\b/i', $lower) === 1) {
            return 'staff_overdue';
        }

        // Follow-up analyzing previously recommended books inside conversation history
        if (! empty($history) && preg_match('/\b(which (one|book)? (is|are) (the )?(best|easiest|hardest|most beginner|shortest|highest rated)|best for beginners?|most advanced|highest rating|compare them|tell me more about (#?\d|the first|the second|the third))\b/i', $lower) === 1) {
            return 'followup_previous';
        }

        if (preg_match('/\b(compare|difference between|better between|\bvs\b|versus|which should i read first)\b/i', $lower) === 1
            && $matchedBooks->count() >= 2) {
            return 'compare';
        }

        if (preg_match('/\b(how long|loan period|return a book|how to borrow|how do i borrow|renew|barcode|scanner|scan|google books|import book|library policy|rules?|fine|late fee)\b/i', $lower) === 1) {
            return 'policy';
        }

        if (preg_match('/\b(how many books|total books|library stats|inventory|overview|summary of library|stats|statistics|how many copies)\b/i', $lower) === 1) {
            return 'library_stats';
        }

        if (preg_match('/\b(available now|available right now|what .* available|in stock|ready to borrow|can i borrow right now|what can i borrow)\b/i', $lower) === 1) {
            return 'available_now';
        }

        if (preg_match('/\b(popular|most borrowed|trending|top books?|most read|best sellers?|frequently borrowed)\b/i', $lower) === 1) {
            return 'popular';
        }

        if (preg_match('/\b(list categories|all categories|what categories|what genres|all genres|what topics|browse categories)\b/i', $lower) === 1) {
            return 'categories';
        }

        if (preg_match('/\b(similar to|like this book|more like)\b/i', $lower) === 1) {
            return 'similar';
        }

        if (preg_match('/\b(recommend|suggest|what should i read|what to read|best books? for|good books? for|looking for|want to learn|learn .* from|already know|i like .* and|books? on|books? about|books? for)\b/i', $lower) === 1) {
            return 'recommend';
        }

        if ($matchedBooks->isNotEmpty() && (
            preg_match('/\b(who wrote|author|isbn|available|copies|copy|left|about|summary|describe|description|tell me more|do you have|is .* in|have .* in|detail|it|that one|that book|this book|them)\b/i', $lower) === 1
            || $matchedBooks->count() === 1
        )) {
            return 'book_detail';
        }

        return 'general';
    }

    /**
     * Format verified recommendations cleanly for mobile Markdown chat.
     *
     * @param  array<int, array<string, mixed>>  $recs
     */
    protected function formatRecommendationsChatReply(string $message, array $recs, ?User $user): string
    {
        if (empty($recs)) {
            return "### No Verified Matches Found\n\nI couldn't find verified published books matching \"{$message}\" right now.\n\n> Tip: Try a broader topic (like **Flutter**, **psychology**, or **algorithms**), or tell me your experience level so I can refine the search.";
        }

        $wantsOrder = $this->wantsLearningOrder($message);
        $detectedLevel = $this->detectDifficultyFromQuery($message);
        $heading = $wantsOrder
            ? '### Recommended Learning Path'
            : ($detectedLevel !== null ? "### {$detectedLevel} Recommendations" : '### Top Verified Picks For You');

        $lines = [];
        foreach ($recs as $idx => $rec) {
            $num = $idx + 1;
            $badgeParts = [$rec['difficulty_level'] ?? 'Intermediate'];
            if (! empty($rec['rating'])) {
                $badgeParts[] = "★ {$rec['rating']}";
            }
            $badgeParts[] = ($rec['in_catalog'] ?? false)
                ? (($rec['available_copies'] ?? 0) > 0 ? "{$rec['available_copies']} available in library" : 'In library (checked out)')
                : 'External verified book';

            $lines[] = "{$num}. **{$rec['title']}** — *{$rec['author']}*\n   - ".implode(' · ', $badgeParts)."\n   - {$rec['reason']}";
        }

        $top = $recs[0];
        $tip = $wantsOrder
            ? "> Start with **#1 {$top['title']}** first, then progress down the list as your confidence grows."
            : "> Top pick: **{$top['title']}** — tap its card below to view details, save it, or ask follow-up questions.";

        $followUp = "\n\n**Want to narrow this down?** Ask *\"Which is best for beginners?\"*, *\"Compare #1 and #2\"*, or tell me your preferred genre and skill level.";

        return "{$heading}\n\n".implode("\n\n", $lines)."\n\n{$tip}{$followUp}";
    }

    /**
     * Analyze books mentioned in the most recent assistant message to answer follow-ups.
     *
     * @param  array<int, array<string, string>>  $history
     * @param  Collection<int, Book>  $allBooks
     * @return array{reply: string, cards: array<int, array<string, mixed>>}
     */
    protected function handleFollowUpPreviousIntent(string $lower, array $history, Collection $allBooks): array
    {
        $mentionedTitles = [];
        foreach (array_reverse($history) as $turn) {
            if (($turn['role'] ?? '') !== 'assistant') {
                continue;
            }
            $content = (string) ($turn['content'] ?? '');
            // Prefer exact titles from numbered recommendation lists first.
            if (preg_match_all('/^\d+\.\s+\*\*([^*]{3,110})\*\*/m', $content, $numMatches)) {
                foreach ($numMatches[1] as $raw) {
                    $mentionedTitles[] = trim($raw);
                }
            } elseif (preg_match_all('/\*\*([^*]{3,90})\*\*/', $content, $matches)) {
                foreach ($matches[1] as $raw) {
                    $clean = trim($raw);
                    if (preg_match('/^(want to|tip|top pick|note|start with|availability|isbn|total borrows|category|level|standard loan|borrowing|returning|i want|i like|verified match)/i', $clean) === 1) {
                        continue;
                    }
                    $mentionedTitles[] = ltrim($clean, '#0123456789. ');
                }
            }
            if (! empty($mentionedTitles)) {
                break;
            }
        }

        $mentionedTitles = array_values(array_unique(array_filter($mentionedTitles)));
        if (empty($mentionedTitles)) {
            return [
                'reply' => "I don't see a previous list of recommendations in this chat yet.\n\n> Tell me a topic (e.g., *\"Recommend programming books\"*) and I'll analyze and rank the best options for you.",
                'cards' => [],
            ];
        }

        // Hydrate real info for up to 4 previously mentioned books
        $analyzed = [];
        foreach (array_slice($mentionedTitles, 0, 4) as $title) {
            $local = $allBooks->first(fn (Book $b): bool => str_contains(strtolower($b->title), strtolower($title)) || str_contains(strtolower($title), strtolower(trim(explode(':', $b->title)[0]))));
            if ($local) {
                $combined = strtolower("{$local->title} {$local->description} {$local->category?->name}");
                $analyzed[] = [
                    'book_id' => $local->id,
                    'google_book_id' => $local->google_book_id,
                    'title' => $local->title,
                    'author' => $local->authors ?? 'Unknown Author',
                    'genre' => $local->category?->name ?? 'General',
                    'description' => $this->shortenDescription($local->description),
                    'isbn' => $local->isbn,
                    'cover_url' => null,
                    'difficulty_level' => $this->inferDifficulty($combined),
                    'rating' => null,
                    'ratings_count' => null,
                    'in_catalog' => true,
                    'available_copies' => (int) $local->available_copies_count,
                    'total_copies' => (int) $local->book_copies_count,
                    'reason' => 'Referenced from your previous conversation.',
                ];

                continue;
            }

            $ext = $this->googleBooksService->searchRealBooks($title, 1)['items'][0] ?? null;
            if ($ext) {
                $desc = trim((string) ($ext['description'] ?? ''));
                $combined = strtolower("{$ext['title']} {$desc} ".implode(' ', $ext['categories'] ?? []));
                $analyzed[] = [
                    'book_id' => null,
                    'google_book_id' => $ext['google_book_id'] ?? null,
                    'title' => $ext['title'],
                    'author' => $ext['authors'] ?: 'Unknown Author',
                    'genre' => $ext['categories'][0] ?? 'General',
                    'description' => $this->shortenDescription($desc),
                    'isbn' => $ext['isbn'] ?? null,
                    'cover_url' => $ext['thumbnail'] ?? null,
                    'difficulty_level' => $this->inferDifficulty($combined),
                    'rating' => $ext['rating'] ?? null,
                    'ratings_count' => $ext['ratings_count'] ?? null,
                    'in_catalog' => false,
                    'available_copies' => 0,
                    'total_copies' => 0,
                    'reason' => 'Verified from your previous recommendations.',
                ];
            }
        }

        if (empty($analyzed)) {
            return [
                'reply' => 'Could you name the book title you want me to analyze? That way I can give you verified details without guessing.',
                'cards' => [],
            ];
        }

        $wantsBeginner = str_contains($lower, 'beginner') || str_contains($lower, 'easiest');
        $wantsRating = str_contains($lower, 'rating') || str_contains($lower, 'rated');

        if ($wantsBeginner) {
            usort($analyzed, fn (array $a, array $b): int => $this->difficultyRank($a['difficulty_level']) <=> $this->difficultyRank($b['difficulty_level']));
            $winner = $analyzed[0];
            $rows = array_map(fn (array $b): string => "| **{$b['title']}** | {$b['difficulty_level']} | ".($b['rating'] ? "★ {$b['rating']}" : '—').' |', $analyzed);

            return [
                'reply' => "### Best Pick for Beginners\n\n| Book | Level | Rating |\n| --- | --- | --- |\n".implode("\n", $rows)."\n\n> Best starting point: **{$winner['title']}** by *{$winner['author']}* ({$winner['difficulty_level']} level).",
                'cards' => $this->recommendationsToChatCards([$winner]),
            ];
        }

        if ($wantsRating) {
            usort($analyzed, fn (array $a, array $b): int => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0));
            $winner = $analyzed[0];
            $rows = array_map(fn (array $b): string => "| **{$b['title']}** | ".($b['rating'] ? "★ {$b['rating']}" : 'Not listed')." | {$b['difficulty_level']} |", $analyzed);
            $highlight = $winner['rating']
                ? "> Highest verified rating: **{$winner['title']}** (**★ {$winner['rating']}**)."
                : '> Ratings are not currently listed for these editions, so consider difficulty and availability below.';

            return [
                'reply' => "### Rating Comparison\n\n| Book | Rating | Level |\n| --- | --- | --- |\n".implode("\n", $rows)."\n\n{$highlight}",
                'cards' => $this->recommendationsToChatCards(array_slice($analyzed, 0, 2)),
            ];
        }

        // Default: specific #N lookup
        $targetIndex = 0;
        if (preg_match('/#?(\d)/', $lower, $m)) {
            $targetIndex = max(0, ((int) $m[1]) - 1);
        } elseif (str_contains($lower, 'second')) {
            $targetIndex = 1;
        } elseif (str_contains($lower, 'third')) {
            $targetIndex = 2;
        }
        $target = $analyzed[$targetIndex] ?? $analyzed[0];
        $ratingText = $target['rating'] ? "★ {$target['rating']}" : 'Not listed';
        $desc = $target['description'] !== '' ? "\n\n{$target['description']}" : '';

        return [
            'reply' => "### {$target['title']}\n\n- **Author:** {$target['author']}\n- **Level:** {$target['difficulty_level']}\n- **Genre:** {$target['genre']}\n- **Rating:** {$ratingText}{$desc}",
            'cards' => $this->recommendationsToChatCards([$target]),
        ];
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     */
    protected function handleGreetingIntent(Collection $allBooks, ?User $user): string
    {
        $name = $user ? " {$user->name}" : '';
        $totalBooks = $allBooks->count();
        $availableTitles = $allBooks->filter(fn (Book $b): bool => (int) $b->available_copies_count > 0)->count();

        $loanLine = '';
        if ($user) {
            $activeCount = $user->loans()->whereNull('returned_at')->count();
            if ($activeCount > 0) {
                $loanLine = "\n\n> You currently have **{$activeCount}** active ".($activeCount === 1 ? 'loan' : 'loans').' — ask *"When are my books due?"* anytime.';
            }
        }

        return "### Hi{$name}! Ready to find your next great read?\n\nWe currently have **{$totalBooks}** catalog titles (**{$availableTitles}** with copies ready to borrow), plus live book verification from Open Library & Google Books.\n\n**Try asking:**\n- *\"I want to learn Flutter from zero\"*\n- *\"I like business and psychology\"*\n- *\"What books are available now?\"*\n- *\"Compare Clean Code and Design Patterns\"*{$loanLine}";
    }

    protected function handleMyLoansIntent(?User $user, string $lower): string
    {
        if (! $user) {
            return '### Sign In Required\n\nPlease sign in so I can check your personal loans and due dates.';
        }

        $activeLoans = $user->loans()
            ->with('bookCopy.book')
            ->whereNull('returned_at')
            ->orderBy('due_at')
            ->get();

        if ($activeLoans->isEmpty()) {
            $returnedCount = $user->loans()->whereNotNull('returned_at')->count();
            if ($returnedCount > 0) {
                return "### My Loans\n\nYou have **no active loans** right now ({$returnedCount} previously returned).\n\n> Ask *\"What books are available now?\"* to discover something ready to borrow!";
            }

            return "### My Loans\n\nYou don't have any active loans yet.\n\n> Ask *\"What books are available now?\"* to pick your first book.";
        }

        $onlyOverdue = str_contains($lower, 'overdue');
        if ($onlyOverdue) {
            $overdueLoans = $activeLoans->filter(fn (Loan $l): bool => $l->due_at !== null && $l->due_at->lt(today()));
            if ($overdueLoans->isEmpty()) {
                return "### Overdue Check\n\n> Great news — you have **no overdue books**! Earliest due date: **{$activeLoans->first()->due_at?->format('M j, Y')}**.";
            }
            $activeLoans = $overdueLoans;
        }

        $rows = $activeLoans->map(function (Loan $loan): string {
            $title = $loan->bookCopy?->book?->title ?? 'Unknown title';
            $dueDate = $loan->due_at?->copy();
            $dueLabel = $dueDate?->format('M j, Y') ?? 'N/A';

            if ($dueDate !== null && $dueDate->lt(today())) {
                $days = (int) $dueDate->diffInDays(today());
                $status = "Overdue {$days}d";
            } elseif ($dueDate !== null && $dueDate->isToday()) {
                $status = 'Due today';
            } elseif ($dueDate !== null) {
                $days = (int) today()->diffInDays($dueDate);
                $status = "{$days}d left";
            } else {
                $status = 'Active';
            }

            return "| **{$title}** | {$dueLabel} | {$status} |";
        })->implode("\n");

        $heading = $onlyOverdue ? '### Your Overdue Loans' : "### Your Active Loans ({$activeLoans->count()})";

        return "{$heading}\n\n| Book | Due Date | Status |\n| --- | --- | --- |\n{$rows}\n\n> Manage returns anytime from **My Loans**.";
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     */
    protected function handleMyFavoritesIntent(?User $user, Collection $allBooks): string
    {
        if (! $user) {
            return '### Sign In Required\n\nPlease sign in so I can view your saved favorite books.';
        }

        $favBooks = $this->resolveUserFavoriteBooks($user, $allBooks);

        if ($favBooks->isEmpty()) {
            return "### Your Favorites\n\nYou haven't favorited any books yet. Tap the heart icon on any recommendation card or book page to save it!";
        }

        $lines = $favBooks->map(function (Book $book): string {
            $avail = (int) $book->available_copies_count;
            $total = (int) $book->book_copies_count;
            $status = $avail > 0 ? "{$avail}/{$total} available" : 'Checked out';

            return "- **{$book->title}** — *{$book->authors}* ({$status})";
        })->implode("\n");

        return "### Your Favorite Books ({$favBooks->count()})\n\n{$lines}";
    }

    protected function handleStaffOverdueIntent(?User $user): string
    {
        if (! $user || (! $user->isAdmin() && ! $user->isLibrarian())) {
            return '### Restricted Access\n\nLibrary-wide overdue records are only visible to librarians and admins.\n\n> Ask *"Do I have any overdue books?"* to check your own loans.';
        }

        $overdueLoans = Loan::with(['bookCopy.book', 'user'])
            ->whereNull('returned_at')
            ->where('due_at', '<', today()->toDateString())
            ->orderBy('due_at')
            ->get();

        if ($overdueLoans->isEmpty()) {
            return "### Library Overdue Loans\n\n> Everything is on time — there are **no overdue loans** across the library.";
        }

        $rows = $overdueLoans->take(8)->map(function (Loan $loan): string {
            $title = $loan->bookCopy?->book?->title ?? 'Unknown';
            $borrower = $loan->user?->name ?? 'Unknown';
            $daysLate = $loan->due_at ? (int) $loan->due_at->diffInDays(today()) : 0;

            return "| **{$title}** | {$borrower} | {$daysLate}d late |";
        })->implode("\n");

        $more = $overdueLoans->count() > 8 ? "\n\n...and ".($overdueLoans->count() - 8).' more in **Overdue Loans**.' : '';

        return "### Overdue Loans ({$overdueLoans->count()})\n\n| Book | Borrower | Late By |\n| --- | --- | --- |\n{$rows}{$more}";
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     * @param  Collection<int, Category>  $categories
     */
    protected function handleLibraryStatsIntent(Collection $allBooks, Collection $categories, bool $isStaff): string
    {
        $totalBooks = $allBooks->count();
        $totalCopies = (int) $allBooks->sum('book_copies_count');
        $availableCopies = (int) $allBooks->sum('available_copies_count');
        $borrowedCopies = max(0, $totalCopies - $availableCopies);
        $availableTitles = $allBooks->filter(fn (Book $b): bool => (int) $b->available_copies_count > 0)->count();

        $staffRows = '';
        if ($isStaff) {
            $overdueCount = Loan::whereNull('returned_at')->where('due_at', '<', today()->toDateString())->count();
            $usersCount = User::count();
            $staffRows = "\n| Registered Users | **{$usersCount}** |\n| Overdue Loans | **{$overdueCount}** |";
        }

        return "### Live Library Snapshot\n\n| Metric | Count |\n| --- | --- |\n| Catalog Titles | **{$totalBooks}** ({$availableTitles} borrowable now) |\n| Physical Copies | **{$totalCopies}** |\n| Available Copies | **{$availableCopies}** |\n| Checked Out | **{$borrowedCopies}** |\n| Categories | **{$categories->count()}** |{$staffRows}";
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     */
    protected function handleAvailableNowIntent(Collection $allBooks): string
    {
        $available = $allBooks
            ->filter(fn (Book $b): bool => (int) $b->available_copies_count > 0)
            ->sortByDesc('available_copies_count')
            ->values();

        if ($available->isEmpty()) {
            return "### Availability Update\n\nEvery physical copy in our catalog is currently checked out.\n\n> Check back soon or ask me for verified external recommendations to read next.";
        }

        $rows = $available->take(6)->map(fn (Book $b): string => "| **{$b->title}** | {$b->category?->name} | {$b->available_copies_count}/{$b->book_copies_count} |")->implode("\n");

        return "### Available Right Now ({$available->count()})\n\n| Book | Category | Copies |\n| --- | --- | --- |\n{$rows}\n\n> Tap any card below to view details, save, or borrow for **14 days**.";
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     */
    protected function handlePopularIntent(Collection $allBooks): string
    {
        $popular = $allBooks->sortByDesc('loans_count')->take(5)->values();
        if ($popular->isEmpty()) {
            return '### Popular Books\n\nThere are no books in the catalog yet.';
        }

        $rows = $popular->map(function (Book $b, int $index): string {
            $rank = $index + 1;
            $avail = (int) $b->available_copies_count;
            $total = (int) $b->book_copies_count;
            $status = $avail > 0 ? "{$avail}/{$total}" : 'Out';

            return "| {$rank} | **{$b->title}** | {$b->loans_count} | {$status} |";
        })->implode("\n");

        return "### Most Borrowed Books\n\n| # | Book | Loans | Available |\n| --- | --- | --- | --- |\n{$rows}";
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Book>  $allBooks
     */
    protected function handleCategoriesIntent(Collection $categories, Collection $allBooks): string
    {
        if ($categories->isEmpty()) {
            return '### Categories\n\nNo categories have been created yet.';
        }

        $lines = $categories->map(fn (Category $c): string => "- **{$c->name}** — {$c->books_count} ".($c->books_count === 1 ? 'book' : 'books'))->implode("\n");

        return "### Library Categories ({$categories->count()})\n\nCovering **{$allBooks->count()}** titles:\n\n{$lines}\n\n> Ask about any topic to get real verified book recommendations!";
    }

    /**
     * @param  Collection<int, Book>  $matchedBooks
     */
    protected function handleCompareIntent(Collection $matchedBooks): string
    {
        $pair = $matchedBooks->take(2)->values();
        $a = $pair[0];
        $b = $pair[1];

        $aLevel = $this->inferDifficulty(strtolower("{$a->title} {$a->description} {$a->category?->name}"));
        $bLevel = $this->inferDifficulty(strtolower("{$b->title} {$b->description} {$b->category?->name}"));

        $tip = ((int) $a->available_copies_count > 0 && (int) $b->available_copies_count === 0)
            ? "\n\n> Tip: **{$a->title}** is available right now if you want to start today."
            : (((int) $b->available_copies_count > 0 && (int) $a->available_copies_count === 0)
                ? "\n\n> Tip: **{$b->title}** is available right now if you want to start today."
                : '');

        return "### Side-by-Side Comparison\n\n| Detail | {$a->title} | {$b->title} |\n| --- | --- | --- |\n| **Author** | {$a->authors} | {$b->authors} |\n| **Category** | {$a->category?->name} | {$b->category?->name} |\n| **Level** | {$aLevel} | {$bLevel} |\n| **Available** | {$a->available_copies_count}/{$a->book_copies_count} | {$b->available_copies_count}/{$b->book_copies_count} |\n| **Total Loans** | {$a->loans_count} | {$b->loans_count} |{$tip}";
    }

    protected function handlePolicyIntent(string $lower): string
    {
        if (str_contains($lower, 'google books') || str_contains($lower, 'import')) {
            return "### Importing Books from Google Books\n\nLibrarians and admins can import real titles from the **Catalog** screen:\n\n1. Tap the **Import** button.\n2. Search by title, author, or ISBN.\n3. Confirm copies and condition — metadata is filled automatically.";
        }

        if (str_contains($lower, 'barcode') || str_contains($lower, 'scan')) {
            return "### Barcode Scanning\n\nEvery physical copy gets a unique barcode (`LIB-XXXXXXXX`).\n\n- Scan any barcode with the **Scanner** screen to check availability instantly.\n- Staff can speed up borrowing and returns right from the scan view.";
        }

        return "### Borrowing Policies\n\n- **Standard Loan Period:** 14 days from checkout.\n- **Borrowing:** Pick an available copy on Book Details or scan its barcode.\n- **Returns & Due Dates:** Track everything inside **My Loans** — or ask me *\"When are my books due?\"*.";
    }

    /**
     * @param  Collection<int, Book>  $matchedBooks
     */
    protected function handleBookDetailIntent(Collection $matchedBooks, string $lower): string
    {
        $book = $matchedBooks->first();
        if (! $book) {
            return "### Book Not Found\n\nI couldn't find that book in our catalog. Try mentioning its exact title, author, or ISBN.";
        }

        $avail = (int) $book->available_copies_count;
        $total = (int) $book->book_copies_count;
        $category = $book->category?->name ?? 'General';
        $authors = $book->authors ?? 'Unknown Author';
        $isbn = $book->isbn ?? 'Not listed';
        $desc = trim((string) ($book->description ?? ''));
        $level = $this->inferDifficulty(strtolower("{$book->title} {$desc} {$category}"));
        $status = $avail > 0 ? "**{$avail}/{$total}** copies available" : ($total > 0 ? "All **{$total}** copies checked out" : 'No copies registered yet');

        if (str_contains($lower, 'who wrote') || str_contains($lower, 'author')) {
            return "### Author Lookup\n\n**{$book->title}** was written by **{$authors}**.\n\n- **Availability:** {$status}";
        }

        if (str_contains($lower, 'isbn')) {
            return "### ISBN Lookup\n\n- **{$book->title}:** `{$isbn}`";
        }

        if (str_contains($lower, 'available') || str_contains($lower, 'copies') || str_contains($lower, 'left')) {
            $tip = $avail > 0
                ? '> Ready to borrow for **14 days** — tap the book card below!'
                : "> All copies are currently out. Ask me for similar books in **{$category}**.";

            return "### Availability: {$book->title}\n\n- **Status:** {$status}\n- **Category:** {$category}\n\n{$tip}";
        }

        $summaryBlock = $desc !== '' ? "\n\n{$desc}" : '';

        return "### {$book->title}\n\n- **Author:** {$authors}\n- **Category:** {$category} · **Level:** {$level}\n- **Availability:** {$status}\n- **ISBN:** `{$isbn}`{$summaryBlock}";
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Book>  $matchedBooks
     * @param  array<string, mixed>|null  $profile
     * @param  array<int, array<string, mixed>>  $cardPayloads
     */
    protected function handleGeneralSearchIntent(
        string $message,
        Collection $allBooks,
        Collection $categories,
        Collection $matchedBooks,
        ?User $user,
        ?array $profile,
        array &$cardPayloads,
    ): string {
        if ($matchedBooks->isNotEmpty()) {
            $lines = $matchedBooks->take(4)->map(function (Book $b): string {
                $avail = (int) $b->available_copies_count;
                $total = (int) $b->book_copies_count;
                $status = $avail > 0 ? "{$avail}/{$total} available" : 'Checked out';

                return "- **{$b->title}** — *{$b->authors}* ({$status})";
            })->implode("\n");

            $cardPayloads = $this->formatMatchedBooks($matchedBooks);

            return "### Catalog Matches\n\n{$lines}\n\n> Tap any card below to inspect details, save it, or ask follow-ups.";
        }

        $keywords = $this->extractKeywords($message);
        if (! empty($keywords) && $user) {
            $recs = $this->generateVerifiedRecommendations($user, $message, $profile ?? $this->normalizeUserProfile($user, $message, []));
            if (! empty($recs)) {
                $cardPayloads = $this->recommendationsToChatCards(array_slice($recs, 0, 4));

                return $this->formatRecommendationsChatReply($message, array_slice($recs, 0, 4), $user);
            }
        }

        $availableTitles = $allBooks->filter(fn (Book $b): bool => (int) $b->available_copies_count > 0)->count();
        $topCats = $categories->sortByDesc('books_count')->take(4)->pluck('name')->implode(', ');

        return "### How Can I Help?\n\nI didn't find an exact catalog match for \"{$message}\". We currently have **{$allBooks->count()}** titles (**{$availableTitles}** available) across {$topCats}.\n\n**Try asking:**\n- *\"What books are available now?\"*\n- *\"I want to learn Flutter from zero\"*\n- *\"I like business and psychology\"*";
    }

    /**
     * Normalize user profile, loans, favorites, reading history, and feedback into a unified context map.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function normalizeUserProfile(User $user, ?string $preferences, array $extra): array
    {
        $loans = $user->loans()->with('bookCopy.book.category')->latest('borrowed_at')->limit(20)->get();
        $borrowedCategoryIds = $loans->pluck('bookCopy.book.category_id')->filter()->unique()->values()->all();
        $historyTitles = $loans->map(fn (Loan $l): string => (string) ($l->bookCopy?->book?->title ?? ''))->filter()->unique()->values()->all();

        $favoriteBooks = $user->favoriteBooks()->with('category')->get();
        $favoriteTitles = $favoriteBooks->pluck('title')->values()->all();
        $favoriteGenres = $favoriteBooks->pluck('category.name')->filter()->unique()->values()->all();

        $reqGenres = $this->stringList($extra['favorite_genres'] ?? []);
        $reqAuthors = $this->stringList($extra['preferred_authors'] ?? []);
        $reqHistory = $this->stringList($extra['reading_history'] ?? []);
        $excludeTitles = $this->stringList($extra['exclude_titles'] ?? []);

        $feedback = is_array($extra['feedback'] ?? null) ? $extra['feedback'] : [];
        $likedTitles = $this->stringList($feedback['liked'] ?? []);
        $dislikedTitles = $this->stringList($feedback['disliked'] ?? []);
        $notInterestedTitles = $this->stringList($feedback['not_interested'] ?? []);
        $alreadyReadTitles = $this->stringList($feedback['already_read'] ?? []);

        $difficulty = isset($extra['difficulty']) && trim((string) $extra['difficulty']) !== ''
            ? ucfirst(strtolower(trim((string) $extra['difficulty'])))
            : null;

        return [
            'preferences' => trim((string) ($preferences ?? '')),
            'learning_goal' => isset($extra['learning_goal']) ? trim((string) $extra['learning_goal']) : null,
            'difficulty' => $difficulty,
            'borrowed_category_ids' => $borrowedCategoryIds,
            'history_titles' => array_values(array_unique(array_merge($historyTitles, $reqHistory))),
            'favorite_titles' => $favoriteTitles,
            'favorite_genres' => array_values(array_unique(array_merge($favoriteGenres, $reqGenres))),
            'preferred_authors' => $reqAuthors,
            'liked_titles' => $likedTitles,
            'disliked_titles' => array_values(array_unique(array_merge($dislikedTitles, $notInterestedTitles))),
            'already_read_titles' => $alreadyReadTitles,
            'exclude_titles' => $excludeTitles,
        ];
    }

    /**
     * Build a detailed recommendation prompt for live LLMs.
     *
     * @param  array<string, mixed>  $profile
     */
    protected function buildRecommendationPrompt(array $profile, string $catalogSnapshot, int $limit): string
    {
        $parts = [
            $profile['preferences'] !== '' ? "User request: {$profile['preferences']}" : '',
            ! empty($profile['difficulty']) ? "Reading difficulty / level: {$profile['difficulty']}" : '',
            ! empty($profile['favorite_genres']) ? 'Favorite genres: '.implode(', ', $profile['favorite_genres']) : '',
            ! empty($profile['preferred_authors']) ? 'Preferred authors: '.implode(', ', $profile['preferred_authors']) : '',
            ! empty($profile['history_titles']) ? 'Reading history: '.implode('; ', array_slice($profile['history_titles'], 0, 10)) : '',
            ! empty($profile['liked_titles']) ? 'Previously liked: '.implode('; ', array_slice($profile['liked_titles'], 0, 8)) : '',
            ! empty($profile['disliked_titles']) ? 'DO NOT recommend (disliked/not interested): '.implode('; ', $profile['disliked_titles']) : '',
            ! empty($profile['already_read_titles']) ? 'DO NOT recommend (already read): '.implode('; ', $profile['already_read_titles']) : '',
            ! empty($profile['exclude_titles']) ? 'DO NOT repeat (already shown): '.implode('; ', $profile['exclude_titles']) : '',
        ];

        $contextBlock = implode("\n", array_filter($parts));

        return <<<PROMPT
{$contextBlock}

Current library catalog:
{$catalogSnapshot}

Recommend {$limit} real, published books. If the user asks to learn from zero, order them from beginner to more advanced. If the user mentions multiple interests, cover both.
Return strictly valid JSON array of objects:
[
  {
    "title": "Exact Published Book Title",
    "author": "Real Author Name",
    "genre": "Genre",
    "difficulty_level": "Beginner|Intermediate|Advanced",
    "reason": "Brief personalized reason"
  }
]
PROMPT;
    }

    /**
     * Verify LLM-returned recommendations against the local catalog or real external book APIs.
     *
     * @param  array<int, mixed>  $recommendations
     * @param  array<string, mixed>  $profile
     * @return array<int, array<string, mixed>>
     */
    protected function verifyAndEnrichRecommendations(array $recommendations, array $profile): array
    {
        $catalog = $this->loadBooksWithCounts();
        $excluded = $this->buildExcludedTitleKeys($profile);
        $result = [];

        foreach ($recommendations as $rec) {
            if (! is_array($rec) || empty($rec['title'])) {
                continue;
            }

            $title = trim((string) $rec['title']);
            $norm = $this->normalizeBookTitle($title);
            if (isset($excluded[$norm])) {
                continue;
            }

            $match = $catalog->first(function (Book $book) use ($norm): bool {
                $bookNorm = $this->normalizeBookTitle($book->title);

                return $norm !== '' && ($bookNorm === $norm || str_contains($bookNorm, $norm) || str_contains($norm, $bookNorm));
            });

            if ($match) {
                $combined = strtolower("{$match->title} {$match->description} {$match->category?->name}");
                $result[] = [
                    'book_id' => $match->id,
                    'google_book_id' => $match->google_book_id,
                    'title' => $match->title,
                    'author' => $match->authors ?? (string) ($rec['author'] ?? 'Unknown Author'),
                    'genre' => $match->category?->name ?? (string) ($rec['genre'] ?? 'General'),
                    'description' => $this->shortenDescription($match->description),
                    'isbn' => $match->isbn,
                    'cover_url' => null,
                    'difficulty_level' => (string) ($rec['difficulty_level'] ?? $this->inferDifficulty($combined)),
                    'rating' => null,
                    'ratings_count' => null,
                    'reason' => (string) ($rec['reason'] ?? 'Matches your reading profile.'),
                    'in_catalog' => true,
                    'available_copies' => (int) $match->available_copies_count,
                    'total_copies' => (int) $match->book_copies_count,
                ];

                continue;
            }

            // Enrich via real external book API (Google Books / Open Library)
            $ext = $this->googleBooksService->searchRealBooks($title, 1)['items'][0] ?? null;
            $result[] = [
                'book_id' => null,
                'google_book_id' => $ext['google_book_id'] ?? null,
                'title' => $ext['title'] ?? $title,
                'author' => $ext['authors'] ?? (string) ($rec['author'] ?? 'Unknown Author'),
                'genre' => $ext['categories'][0] ?? (string) ($rec['genre'] ?? 'General'),
                'description' => $this->shortenDescription($ext['description'] ?? null),
                'isbn' => $ext['isbn'] ?? null,
                'cover_url' => $ext['thumbnail'] ?? null,
                'difficulty_level' => (string) ($rec['difficulty_level'] ?? 'Intermediate'),
                'rating' => $ext['rating'] ?? null,
                'ratings_count' => $ext['ratings_count'] ?? null,
                'reason' => (string) ($rec['reason'] ?? 'Matches your reading profile.'),
                'in_catalog' => false,
                'available_copies' => 0,
                'total_copies' => 0,
            ];
        }

        return $this->deduplicateRecommendations($result);
    }

    /**
     * Detect user skill level from natural-language text.
     */
    protected function detectDifficultyFromQuery(string $text): ?string
    {
        $lower = strtolower($text);
        if (preg_match('/\b(from zero|from scratch|complete beginner|absolute beginner|beginner|beginners|new to|starting out|introductory|basics? of)\b/i', $lower) === 1
            && ! str_contains($lower, 'already know basic')) {
            return 'Beginner';
        }
        if (preg_match('/\b(already know basic|intermediate|beyond basics?|next level|some experience|level up)\b/i', $lower) === 1) {
            return 'Intermediate';
        }
        if (preg_match('/\b(advanced|expert|deep dive|mastery|senior)\b/i', $lower) === 1) {
            return 'Advanced';
        }

        return null;
    }

    protected function wantsLearningOrder(string $text): bool
    {
        return preg_match('/\b(from zero|from scratch|learning order|learning path|step by step|roadmap|where to start|start to finish)\b/i', strtolower($text)) === 1;
    }

    /**
     * Extract multiple topics from queries like "I like business and psychology".
     *
     * @return array<int, string>
     */
    protected function extractMultiTopics(string $text): array
    {
        if (preg_match('/\b(?:like|love|enjoy|interested in|about|on|for)\s+([a-z0-9\s,&+\/-]{3,60})$/i', trim($text), $m)) {
            $phrase = strtolower($m[1]);
        } else {
            $phrase = strtolower($text);
        }

        $parts = preg_split('/\s+(?:and|&|\+)\s+|,\s*/', $phrase) ?: [];
        $topics = [];
        foreach ($parts as $part) {
            $kws = $this->extractKeywords($part);
            if (! empty($kws)) {
                $topics[] = implode(' ', array_slice($kws, 0, 2));
            }
        }

        return array_values(array_unique($topics));
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, bool>
     */
    protected function buildExcludedTitleKeys(array $profile): array
    {
        $excluded = [];
        foreach (array_merge(
            $profile['disliked_titles'] ?? [],
            $profile['already_read_titles'] ?? [],
            $profile['exclude_titles'] ?? [],
        ) as $title) {
            $norm = $this->normalizeBookTitle((string) $title);
            if ($norm !== '') {
                $excluded[$norm] = true;
            }
        }

        return $excluded;
    }

    protected function normalizeBookTitle(string $title): string
    {
        $short = trim(explode(':', $title)[0]);
        $stripped = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($short)));

        return $stripped;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function arrayContainsNormalizedTitle(array $items, string $normKey): bool
    {
        foreach ($items as $item) {
            if ($this->normalizeBookTitle((string) ($item['title'] ?? '')) === $normKey) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove duplicate recommendations by normalized title or ISBN.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function deduplicateRecommendations(array $items): array
    {
        $seenTitles = [];
        $seenIsbns = [];
        $unique = [];

        foreach ($items as $item) {
            $normTitle = $this->normalizeBookTitle((string) ($item['title'] ?? ''));
            $isbn = preg_replace('/[^0-9Xx]/', '', (string) ($item['isbn'] ?? '')) ?? '';

            if ($normTitle === '' || isset($seenTitles[$normTitle])) {
                continue;
            }
            if ($isbn !== '' && strlen($isbn) >= 10 && isset($seenIsbns[$isbn])) {
                continue;
            }

            $seenTitles[$normTitle] = true;
            if ($isbn !== '' && strlen($isbn) >= 10) {
                $seenIsbns[$isbn] = true;
            }
            $unique[] = $item;
        }

        return $unique;
    }

    /**
     * Convert recommendation items into compact rich chat card payloads.
     *
     * @param  array<int, array<string, mixed>>  $recs
     * @return array<int, array<string, mixed>>
     */
    protected function recommendationsToChatCards(array $recs): array
    {
        return array_values(array_map(fn (array $rec): array => [
            'id' => (int) ($rec['book_id'] ?? 0),
            'google_book_id' => $rec['google_book_id'] ?? null,
            'title' => (string) ($rec['title'] ?? ''),
            'authors' => (string) ($rec['author'] ?? 'Unknown Author'),
            'category' => (string) ($rec['genre'] ?? 'General'),
            'description' => $rec['description'] ?? null,
            'isbn' => $rec['isbn'] ?? null,
            'cover_url' => $rec['cover_url'] ?? null,
            'difficulty_level' => (string) ($rec['difficulty_level'] ?? 'Intermediate'),
            'rating' => $rec['rating'] ?? null,
            'ratings_count' => $rec['ratings_count'] ?? null,
            'reason' => (string) ($rec['reason'] ?? ''),
            'in_catalog' => (bool) ($rec['in_catalog'] ?? false),
            'available_copies' => (int) ($rec['available_copies'] ?? 0),
            'total_copies' => (int) ($rec['total_copies'] ?? 0),
            'learning_order' => $rec['learning_order'] ?? null,
        ], $recs));
    }

    /**
     * @return array<int, string>
     */
    protected function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($v): string => trim((string) $v), $value),
            fn (string $v): bool => $v !== ''
        ));
    }

    protected function shortenDescription(?string $description): string
    {
        $clean = trim(strip_tags((string) ($description ?? '')));
        if ($clean === '') {
            return '';
        }

        return mb_strlen($clean) > 180 ? mb_substr($clean, 0, 177).'…' : $clean;
    }

    protected function difficultyRank(string $difficulty): int
    {
        return match (strtolower($difficulty)) {
            'beginner' => 1,
            'intermediate' => 2,
            'advanced' => 3,
            default => 2,
        };
    }

    /**
     * Find books relevant to the current message, falling back to recent history for follow-ups.
     *
     * @param  array<int, array<string, string>>  $history
     * @param  Collection<int, Book>  $allBooks
     * @return Collection<int, Book>
     */
    protected function findRelevantBooks(string $message, array $history, Collection $allBooks): Collection
    {
        $lower = strtolower($message);
        $keywords = $this->extractKeywords($message);
        $expanded = $this->expandKeywords($keywords);

        $scored = [];
        foreach ($allBooks as $book) {
            $score = $this->scoreBookAgainstQuery($book, $lower, $keywords, $expanded);
            if ($score > 0) {
                $scored[] = ['book' => $book, 'score' => $score];
            }
        }

        if (! empty($scored)) {
            usort($scored, fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            if ($scored[0]['score'] >= 20) {
                $scored = array_values(array_filter($scored, fn (array $item): bool => $item['score'] >= 20));
            }

            return new Collection(array_map(fn (array $item): Book => $item['book'], array_slice($scored, 0, 5)));
        }

        $looksLikeFollowUp = preg_match('/\b(it|its|that|that one|that book|this book|those|them|the book|copies left|who wrote it|any left|more info|tell me more|summary|isbn)\b/i', $lower) === 1;
        if ($looksLikeFollowUp && ! empty($history)) {
            foreach (array_reverse($history) as $turn) {
                $turnText = strtolower((string) ($turn['content'] ?? ''));
                if ($turnText === '') {
                    continue;
                }

                $historyHits = [];
                foreach ($allBooks as $book) {
                    $titleLower = strtolower($book->title);
                    $shortTitle = strtolower(trim(explode(':', $book->title)[0]));
                    if (str_contains($turnText, $titleLower) || ($shortTitle !== '' && strlen($shortTitle) >= 4 && str_contains($turnText, $shortTitle))) {
                        $historyHits[] = $book;
                    }
                }

                if (! empty($historyHits)) {
                    return new Collection($historyHits);
                }
            }
        }

        return new Collection;
    }

    /**
     * @param  array<int, string>  $keywords
     * @param  array<int, string>  $expandedKeywords
     */
    protected function scoreBookAgainstQuery(Book $book, string $rawLower, array $keywords, array $expandedKeywords): int
    {
        $title = strtolower($book->title);
        $shortTitle = strtolower(trim(explode(':', $book->title)[0]));
        $authors = strtolower((string) ($book->authors ?? ''));
        $category = strtolower((string) ($book->category?->name ?? ''));
        $isbn = strtolower((string) ($book->isbn ?? ''));
        $description = strtolower((string) ($book->description ?? ''));

        $score = 0;

        if ($shortTitle !== '' && strlen($shortTitle) >= 4 && str_contains($rawLower, $shortTitle)) {
            $score += 20;
        }

        if ($isbn !== '' && str_contains($rawLower, str_replace('-', '', $isbn))) {
            $score += 25;
        }

        foreach ($keywords as $kw) {
            if (str_contains($title, $kw)) {
                $score += 6;
            }
            if (str_contains($category, $kw)) {
                $score += 4;
            }
            if (str_contains($authors, $kw)) {
                $score += 5;
            }
            if (str_contains($description, $kw)) {
                $score += 2;
            }
        }

        foreach ($expandedKeywords as $syn) {
            if (in_array($syn, $keywords, true)) {
                continue;
            }
            if (str_contains($title, $syn)) {
                $score += 4;
            }
            if (str_contains($category, $syn)) {
                $score += 3;
            }
            if (str_contains($authors, $syn)) {
                $score += 3;
            }
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    protected function extractKeywords(string $text): array
    {
        $cleaned = strtolower((string) preg_replace('/[^a-zA-Z0-9\s#+-]/', ' ', $text));
        $tokens = preg_split('/\s+/', trim($cleaned)) ?: [];

        $result = [];
        foreach ($tokens as $token) {
            if ($token === '' || in_array($token, self::STOP_WORDS, true)) {
                continue;
            }
            if (strlen($token) < 3 && ! in_array($token, self::SHORT_KEYWORDS, true)) {
                continue;
            }
            $result[] = $token;
        }

        return array_values(array_unique($result));
    }

    /**
     * @param  array<int, string>  $keywords
     * @return array<int, string>
     */
    protected function expandKeywords(array $keywords): array
    {
        $expanded = $keywords;
        foreach ($keywords as $kw) {
            if (isset(self::SYNONYMS[$kw])) {
                foreach (self::SYNONYMS[$kw] as $syn) {
                    $expanded[] = $syn;
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    /**
     * @return Collection<int, Book>
     */
    protected function loadBooksWithCounts(): Collection
    {
        return Book::with('category')
            ->withCount(['bookCopies', 'availableCopies', 'loans'])
            ->get();
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     * @return Collection<int, Book>
     */
    protected function resolveUserFavoriteBooks(?User $user, Collection $allBooks): Collection
    {
        if (! $user) {
            return new Collection;
        }

        $favIds = $user->favoriteBooks()->pluck('books.id')->all();

        return $allBooks->whereIn('id', $favIds)->values();
    }

    /**
     * @param  Collection<int, Book>  $allBooks
     * @return Collection<int, Book>
     */
    protected function resolveUserLoanBooks(?User $user, Collection $allBooks): Collection
    {
        if (! $user) {
            return new Collection;
        }

        $bookIds = $user->loans()
            ->with('bookCopy')
            ->whereNull('returned_at')
            ->get()
            ->pluck('bookCopy.book_id')
            ->filter()
            ->unique()
            ->all();

        return $allBooks->whereIn('id', $bookIds)->values();
    }

    /**
     * @param  Collection<int, Book>  $books
     * @return array<int, array<string, mixed>>
     */
    protected function formatMatchedBooks(Collection $books): array
    {
        return $books->take(4)->map(function (Book $book): array {
            $combined = strtolower("{$book->title} {$book->description} {$book->category?->name}");

            return [
                'id' => $book->id,
                'google_book_id' => $book->google_book_id,
                'title' => $book->title,
                'authors' => $book->authors ?? 'Unknown Author',
                'category' => $book->category?->name ?? 'General',
                'description' => $this->shortenDescription($book->description),
                'isbn' => $book->isbn,
                'cover_url' => null,
                'difficulty_level' => $this->inferDifficulty($combined),
                'rating' => null,
                'ratings_count' => null,
                'reason' => '',
                'in_catalog' => true,
                'available_copies' => (int) ($book->available_copies_count ?? 0),
                'total_copies' => (int) ($book->book_copies_count ?? 0),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Book>  $matchedBooks
     * @return array<int, string>
     */
    protected function buildContextualSuggestions(string $message, Collection $matchedBooks, ?User $user, string $intent = ''): array
    {
        $isStaff = $user !== null && ($user->isAdmin() || $user->isLibrarian());
        $normalizedMsg = strtolower(trim($message));

        if ($intent === 'recommend' || $intent === 'similar') {
            $candidates = [
                'Which is best for beginners?',
                'Which has the highest rating?',
                'What books are available now?',
            ];
        } elseif ($intent === 'book_detail' && $matchedBooks->isNotEmpty()) {
            $firstTitle = trim(explode(':', $matchedBooks->first()->title)[0]);
            $candidates = [
                str_contains($normalizedMsg, 'available') ? "Who wrote {$firstTitle}?" : "Is {$firstTitle} available?",
                "Find books similar to {$firstTitle}",
                'What books are available now?',
            ];
        } elseif ($intent === 'my_loans') {
            $candidates = [
                'What books are available now?',
                'My favorites',
                'Recommend my next read',
            ];
        } elseif ($intent === 'available_now') {
            $candidates = [
                'Most popular books',
                'When are my books due?',
                'Browse categories',
            ];
        } elseif ($intent === 'staff_overdue') {
            $candidates = [
                'Library stats',
                'Most popular books',
                'What books are available now?',
            ];
        } elseif ($isStaff) {
            $candidates = [
                'Any overdue loans?',
                'Library stats',
                'What books are available now?',
            ];
        } else {
            $candidates = [
                'What books are available now?',
                'When are my books due?',
                'Most popular books',
            ];
        }

        return array_values(array_filter(
            $candidates,
            fn (string $suggestion): bool => strtolower(trim($suggestion)) !== $normalizedMsg
        ));
    }

    /**
     * @return array<int, string>
     */
    protected function inferThemesFromText(string $combined, string $categoryName): array
    {
        $themeMap = [
            'algorithm' => 'Algorithms & Data Structures',
            'complexity' => 'Complexity Analysis',
            'design pattern' => 'Reusable Design Patterns',
            'object-oriented' => 'Object-Oriented Architecture',
            'clean' => 'Clean Code & Readability',
            'agile' => 'Agile Craftsmanship',
            'refactor' => 'Refactoring & Maintainability',
            'intelligence' => 'Artificial Intelligence',
            'agent' => 'Intelligent Agents',
            'database' => 'Database Architecture',
            'sql' => 'Relational Queries & Modeling',
            'transaction' => 'Transactions & Concurrency',
        ];

        $themes = [$categoryName];
        foreach ($themeMap as $needle => $label) {
            if (str_contains($combined, $needle)) {
                $themes[] = $label;
            }
        }

        if (count($themes) < 3) {
            $themes[] = 'Core Principles';
            $themes[] = 'Practical Application';
        }

        return array_slice(array_values(array_unique($themes)), 0, 4);
    }

    protected function inferDifficulty(string $combined): string
    {
        if (preg_match('/\b(beginner|beginners|from zero|crash course|head first|for dummies|getting started|basics?|fundamentals?|introductory|easy|learn)\b/i', $combined) === 1
            && ! str_contains($combined, 'algorithm')) {
            return 'Beginner';
        }

        if (preg_match('/\b(algorithm|advanced|comprehensive|deep dive|internals|distributed|compiler|kernel|theory|graduate)\b/i', $combined) === 1) {
            return 'Advanced';
        }

        return 'Intermediate';
    }

    protected function inferTargetAudience(string $combined, string $categoryName, string $difficulty): string
    {
        return match ($difficulty) {
            'Beginner' => "Newcomers and students starting out in {$categoryName}",
            'Advanced' => "Upper-level students, researchers, and experienced practitioners in {$categoryName}",
            default => "Students, developers, and readers building strong skills in {$categoryName}",
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function extractJsonArray(string $text): array
    {
        $stripped = preg_replace('/```(?:json)?\s*|\s*```/', '', $text) ?? $text;
        if (preg_match('/\[.*\]/s', $stripped, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $text): array
    {
        $stripped = preg_replace('/```(?:json)?\s*|\s*```/', '', $text) ?? $text;
        if (preg_match('/\{.*\}/s', $stripped, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
