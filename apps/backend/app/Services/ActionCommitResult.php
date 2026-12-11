<?php

namespace App\Services;

class ActionCommitResult
{
    public const COMMITTED = 'committed';

    public const ALREADY_COMPLETED = 'already_completed';

    public const IGNORED_SALES_OWNED = 'ignored_sales_owned';

    public const STALE_VERSION = 'stale_version';

    public function __construct(
        public readonly string $status,
        public readonly ?string $action,
        public readonly ?string $outboundMessageId,
        public readonly ?string $handoffId,
        public readonly int $conversationVersion,
        public readonly ?string $reason,
    ) {}
}
