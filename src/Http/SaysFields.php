<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Handler;
use Crab\Contracts\Http\Middleware;
use Crab\Contracts\Http\Request;
use Crab\Deck\Form\HasFields;
use Crab\Deck\Form\Meanwhile;
use Crab\Http\ErrorResponse;
use Crab\Http\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Around what takes a form: an error about fields of it is answered with what is wrong with each.
 */
final readonly class SaysFields implements Middleware
{
    public function handle(Request $request, Handler $next): ResponseInterface
    {
        try {
            return $next->handle($request);
        } catch (Meanwhile $error) {
            return Response::json(['error' => [
                'status' => $error->status,
                'message' => $error->getMessage(),
                'fields' => $error->fields(),
                'now' => $error->now,
            ]], $error->status);
        } catch (HasFields $error) {
            return ErrorResponse::make($request, 422, $error->getMessage(), fields: $error->fields());
        }
    }
}
