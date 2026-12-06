<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Execution\ExecutionReport;

/**
 * "How this page works": the SDK calls behind a page, what they cost just now, and why they are
 * written the way they are. It shows code and counts only: no key, no headers, no request ids and
 * no raw responses.
 */
final class Explain
{
    /** @var list<array{label: string, report: ExecutionReport}> */
    private array $runs = [];

    /**
     * @param string       $code  the page's SDK usage, as a reader would write it
     * @param list<string> $notes short explanations (HTML-escaped when shown)
     */
    public function __construct(
        public readonly string $code,
        public readonly array $notes = [],
    ) {}

    /** Records what one terminal (or one `concurrently()` batch) did. */
    public function ran(string $label, ?ExecutionReport $report): self
    {
        if ($report !== null) {
            $this->runs[] = ['label' => $label, 'report' => $report];
        }

        return $this;
    }

    /** @return list<array{label: string, report: ExecutionReport}> */
    public function runs(): array
    {
        return $this->runs;
    }
}
