<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Psr\Http\Message\ServerRequestInterface;

final class Paging
{
    /**
     * The `limit` and `cursor` query parameters of a list (1 to 100, 50 by default), plus other allowed ones.
     *
     * @param list<string> $extra other query parameters this endpoint accepts
     * @return array{limit: int, cursor: string|null, query: array<string, mixed>}
     */
    public static function read(ServerRequestInterface $request, array $extra = []): array
    {
        $query = $request->getQueryParams();
        $fields = new Fields($query, ['limit', 'cursor', ...$extra]);
        $cursor = $fields->string('cursor', min: 1, max: 128, required: false);
        $limit = 50;
        if (array_key_exists('limit', $query)) {
            $given = $query['limit'];
            if (!is_string($given) || preg_match('/^[0-9]{1,3}$/', $given) !== 1 || (int) $given < 1 || (int) $given > 100) {
                $fields->error('limit', 'Must be a whole number from 1 to 100');
            } else {
                $limit = (int) $given;
            }
        }
        $fields->done();

        return ['limit' => $limit, 'cursor' => $cursor, 'query' => $query];
    }
}
