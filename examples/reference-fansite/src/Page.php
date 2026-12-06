<?php

declare(strict_types=1);

namespace FurniClub;

/** One route's page: reads the request, makes its SDK calls, and returns what to render. */
interface Page
{
    /** @param array<string, string> $params route parameters, decoded */
    public function handle(Context $ctx, array $params): PageResult|Response;
}
