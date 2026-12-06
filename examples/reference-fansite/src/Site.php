<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Client;
use Throwable;

/**
 * The front controller: route → page → layout. Each request uses one SDK client, and every
 * failure becomes a page that says what kind of failure it was.
 */
final class Site
{
    /** @param (\Closure(Config): Client)|null $clientFactory for tests; defaults to ClientFactory::create */
    public function __construct(
        private readonly Config $config,
        private readonly ?\Closure $clientFactory = null,
    ) {}

    public function handle(Request $request): Response
    {
        $asked = $request->query['hotel'] ?? null;
        $hotel = Hotels::parse($asked) ?? $this->config->hotel;
        $notice = $asked !== null && Hotels::parse($asked) === null ? 'We don’t know that hotel, so you’re seeing '.Hotels::label($hotel).'.' : null;

        $links = new Links($hotel, $request);
        $imagery = new Imagery($this->config->imageBase);
        $view = new View($this->config->root.'/templates', new Html($links, $imagery, $hotel));

        $route = Router::match($request->path);
        try {
            if ($route === null) {
                $result = self::notFound('There’s no page here.', 'Maybe it moved, or the link has a typo.');
            } else {
                [$pageClass, $params] = $route;
                $client = ($this->clientFactory ?? ClientFactory::create(...))($this->config);
                $page = new $pageClass();
                $result = $page->handle(new Context($this->config, $client, $hotel, $request, $links, $imagery), $params);
                if ($result instanceof Response) {
                    return $result;
                }
            }
        } catch (Throwable $e) {
            Failure::log($this->config->varDir('log/site.log'), $e, $request->path);
            $failure = Failure::of($e);
            $result = new PageResult('error', $failure->title, ['failure' => $failure], status: $failure->status);
        }

        $html = $view->render('layout', [
            'page' => $result,
            'content' => $view->render($result->template, $result->vars),
            'notice' => $result->notice ?? $notice,
            'fixture' => $this->config->isFixture(),
            'hotelSwitch' => $links->hotelSwitch(),
            'hotelCodes' => Hotels::codes(),
        ]);

        $headers = [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => self::csp($imagery),
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cache-Control' => 'no-cache',
        ];
        if (isset($failure) && $failure->retryAfter !== null) {
            $headers['Retry-After'] = (string) $failure->retryAfter;
        }

        return new Response($result->status, $html, $headers);
    }

    public static function notFound(string $title, string $message): PageResult
    {
        return new PageResult('not-found', $title, ['title' => $title, 'message' => $message], status: 404);
    }

    private static function csp(Imagery $imagery): string
    {
        $images = trim("'self' data: ".($imagery->origin() ?? ''));

        return "default-src 'self'; img-src $images; style-src 'self'; script-src 'self'; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
    }
}
