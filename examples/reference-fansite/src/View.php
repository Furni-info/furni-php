<?php

declare(strict_types=1);

namespace FurniClub;

use RuntimeException;

/**
 * Renders plain PHP templates (`templates/*.phtml`). Every template receives its variables plus
 * `$h`, the escaping and formatting helpers. Anything from the API is text and goes through
 * `$h->e()`.
 */
final class View
{
    public function __construct(
        private readonly string $directory,
        private readonly Html $h,
    ) {}

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = []): string
    {
        $file = $this->directory.'/'.$template.'.phtml';
        if (! is_file($file)) {
            throw new RuntimeException("No template $template.");
        }
        $vars['h'] = $this->h;
        $vars['view'] = $this;

        return (static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }

            return (string) ob_get_clean();
        })($file, $vars);
    }
}
