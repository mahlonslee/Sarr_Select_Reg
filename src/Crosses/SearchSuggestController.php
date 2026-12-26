<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * The suggestions under the search boxes (D171).
 *
 *   /search/suggest?q=…&in=records|plants|crosses|cultivars   JSON, anyone may ask
 *
 * Answers {"suggestions": [{code, kind, label, url}, …]}, at most
 * SearchSuggestions::MAX, read by public/assets/js/search-suggest.js.
 * What is offered, and why it is safe to offer to anyone, is in
 * SearchSuggestions. A visitor who asks too often in a minute is answered
 * 429 with no suggestions; the search box itself still works.
 */
final class SearchSuggestController extends Controller
{
    /** Lookups one visitor may make in RATE_WINDOW_SECONDS: a fast typist with a pause after each key is far below it. */
    public const RATE_LIMIT = 120;
    public const RATE_WINDOW_SECONDS = 60;
    private const RATE_ACTION = 'search_suggest';

    /** @param array<string, string> $params */
    public function suggest(Request $request, array $params): Response
    {
        $limiter = $this->app->rateLimiter();
        $visitor = $request->visitorKey();
        if ($limiter->tooMany(self::RATE_ACTION, $visitor, self::RATE_LIMIT, self::RATE_WINDOW_SECONDS)) {
            return Response::json(['suggestions' => []], 429)->withHeaders(['Retry-After' => (string) self::RATE_WINDOW_SECONDS]);
        }
        $limiter->hit(self::RATE_ACTION, $visitor);

        $view = $this->app->view();
        $matches = $this->app->searchSuggestions()->for(
            $request->query('q'),
            SuggestScope::fromQuery($request->query('in'))
        );

        return Response::json([
            'suggestions' => array_map(static fn (RecordMatch $match): array => $match->toArray($view->url($match->path)), $matches),
        ])->withHeaders([
            // The same for every visitor, and it changes only when records are added: a short private cache.
            'Cache-Control' => 'private, max-age=60',
        ]);
    }
}
