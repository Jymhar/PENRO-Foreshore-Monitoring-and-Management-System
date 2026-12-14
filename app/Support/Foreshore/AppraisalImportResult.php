<?php

namespace App\Support\Foreshore;

/**
 * Counts returned after an import run.
 */
final readonly class AppraisalImportResult
{
    public function __construct(
        public int $created,
        public int $skipped,
        public int $statusLogs,
        public int $remarks,
        public int $municipalities,
        public int $barangays,
        public int $cenros,
    ) {}
}
