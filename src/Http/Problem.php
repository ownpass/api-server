<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

final class Problem
{
    public static function response(ProblemException $e): ResponseInterface
    {
        $body = ['type' => 'about:blank', 'title' => $e->title, 'status' => $e->status, 'code' => $e->problemCode];
        if ($e->errors !== []) {
            $body['errors'] = $e->errors;
        }

        $body += $e->extra;

        $headers = ['Content-Type' => 'application/problem+json'] + $e->headers;

        return new JsonResponse($body, $e->status, $headers);
    }
}
