<?php

namespace App\Reports;

use Carbon\CarbonImmutable;

/**
 * Validated report filters. Always built through ReportRunner::filters(), which checks the
 * branch belongs to the current centre and that the date range is sensible.
 */
final class ReportFilters
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $branchId,
        public readonly ?string $branchName,
        public readonly ?int $doctorId = null,
        public readonly ?string $search = null,
    ) {}

    /** LIKE pattern for the search text. */
    public function like(): ?string
    {
        return $this->search === null ? null : '%' . $this->search . '%';
    }

    /** Start of the first day, for timestamp columns. */
    public function start(): string { return $this->from->startOfDay()->toDateTimeString(); }

    /** End of the last day, for timestamp columns. */
    public function end(): string { return $this->to->endOfDay()->toDateTimeString(); }

    public function label(): string
    {
        $range = $this->from->isSameDay($this->to)
            ? $this->from->format('d M Y')
            : $this->from->format('d M Y') . ' – ' . $this->to->format('d M Y');
        return $range . ' · ' . ($this->branchName ?? 'All branches') . ($this->search !== null ? ' · matching “' . $this->search . '”' : '');
    }

    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'branch_id' => $this->branchId, 'doctor_id' => $this->doctorId, 'q' => $this->search];
    }
}
