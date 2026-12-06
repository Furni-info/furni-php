<?php

declare(strict_types=1);

namespace FurniClub;

/** What a page hands to the layout: its template and variables, title, status and explanation. */
final class PageResult
{
    /**
     * @param array<string, mixed> $vars variables for the page template
     * @param string               $nav  the active navigation entry: discover, furni, bundles, crafting or about
     */
    public function __construct(
        public readonly string $template,
        public readonly string $title,
        public readonly array $vars = [],
        public readonly string $nav = '',
        public readonly int $status = 200,
        public readonly ?Explain $explain = null,
        public readonly ?string $notice = null,
    ) {}
}
