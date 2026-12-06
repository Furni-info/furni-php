<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use FurniClub\Context;
use FurniClub\Page;
use FurniClub\PageResult;

/** `/about`: what this site is, where its data and pictures come from. No API requests. */
final class AboutPage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        return new PageResult('about', 'About Furni Club', [
            'fixture' => $ctx->config->isFixture(),
            'images' => $ctx->imagery->enabled(),
        ], nav: 'about');
    }
}
