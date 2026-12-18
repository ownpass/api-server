<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ListRecordsHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly RecordService $records)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $query = $request->getQueryParams();
        $fields = new Fields($query, ['since', 'limit']);
        $since = $fields->string('since', min: 1, max: 128, required: false);
        $limit = 200;
        if (array_key_exists('limit', $query)) {
            $given = $query['limit'];
            if (!is_string($given) || preg_match('/^[0-9]{1,3}$/', $given) !== 1 || (int) $given < 1 || (int) $given > 500) {
                $fields->error('limit', 'Must be a whole number from 1 to 500');
            } else {
                $limit = (int) $given;
            }
        }
        $fields->done();

        return new JsonResponse($this->records->list($auth, $since, $limit), 200, ['Cache-Control' => 'no-store']);
    }
}
