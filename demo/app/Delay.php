<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Http\Handler;
use Crab\Contracts\Http\Middleware;
use Crab\Contracts\Http\Request;
use Crab\Engine\Async\Async;
use Crab\Engine\EventLoop;
use Psr\Http\Message\ResponseInterface;

/**
 * Answers the panel late, as a slow connection would, without holding the worker.
 */
final readonly class Delay implements Middleware
{
    private float $seconds;

    public function __construct(Config $config)
    {
        $this->seconds = (int) $config->get('demo.delay') / 1000;
    }

    public function handle(Request $request, Handler $next): ResponseInterface
    {
        $response = $next->handle($request);
        if ($this->seconds > 0 && str_starts_with($request->getUri()->getPath(), '/admin/api/')) {
            Async::sleep(EventLoop::current(), $this->seconds);
        }
        return $response;
    }
}
