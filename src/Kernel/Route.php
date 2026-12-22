<?php

/*************
 * ONE ROUTE *
 *************/

declare(strict_types=1);

namespace PhpChess\Kernel;

use Closure;
use PhpChess\Http\Request;
use PhpChess\Http\Response;

/**
 * One route: an HTTP method, a path pattern, who may open it, and the code that answers it.
 *
 * Path patterns are plain paths with named parts in braces, for example
 * "/game/{id}". A named part matches one path segment (no "/").
 *
 * Only GET and POST exist: GET reads, POST changes. A route that
 * changes state is registered as POST, so the router refuses it on GET.
 *
 * "access" says who may open it (Access). "featureSwitch" names the
 * switch it belongs to; when that switch is off the route answers 404.
 *
 * Used by Kernel, RouteMatch and Router.
 */
final class Route
{
    /**
     * @param 'GET'|'POST' $method (PHPStan strict code check)
     * @param Closure(Request, array<string, string>): Response $handler
     *        receives the request and the named path parts, returns the response (PHPStan strict code check)
     * @param string      $access         one of the Access constants
     * @param string|null $featureSwitch  a FeatureSwitches name, or null when always on (PHPStan strict code check)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $pattern,
        public readonly Closure $handler,
        public readonly string $access = Access::EVERYONE,
        public readonly ?string $featureSwitch = null,
    ) {
    }

    /*********************
     * ROUTE: MATCH PATH *
     *********************/

    /**
     * Compares a path with this route's pattern.
     *
     * @return array<string, string>|null the named parts when it matches, null when not (PHPStan strict code check)
     */
    public function matchPath(string $path): ?array
    {
        $patternParts = explode('/', trim($this->pattern, '/'));
        $pathParts = explode('/', trim($path, '/'));

        if (count($patternParts) !== count($pathParts)) {
            return null;
        }

        $namedParts = [];
        foreach ($patternParts as $index => $patternPart) {
            $pathPart = $pathParts[$index];

            $isNamedPart = str_starts_with($patternPart, '{') && str_ends_with($patternPart, '}');
            if ($isNamedPart) {
                if ($pathPart === '') {
                    return null;
                }
                $namedParts[substr($patternPart, 1, -1)] = rawurldecode($pathPart);
                continue;
            }

            if ($patternPart !== $pathPart) {
                return null;
            }
        }

        return $namedParts;
    }
}
