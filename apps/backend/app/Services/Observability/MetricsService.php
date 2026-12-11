<?php

namespace App\Services\Observability;

use App\Models\AgentDecision;
use App\Models\AuditEvent;
use App\Models\InboundEvent;
use App\Models\OutboxEvent;
use App\Models\SalesHandoff;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lightweight Prometheus exposition derived from authoritative database rows
 * (STORY-025). Telemetry is best-effort: a failed metric read must never
 * affect business processing.
 */
class MetricsService
{
    public function render(): string
    {
        try {
            return $this->build();
        } catch (Throwable) {
            return "# metrics temporarily unavailable\n";
        }
    }

    private function build(): string
    {
        $lines = [
            '# HELP leadflow_webhook_events_total Inbound webhook outcomes.',
            '# TYPE leadflow_webhook_events_total counter',
            'leadflow_webhook_events_total{outcome="accepted"} '.InboundEvent::query()->count(),
            'leadflow_webhook_events_total{outcome="duplicate"} '.$this->auditCount('inbound_event.duplicate'),
            'leadflow_webhook_events_total{outcome="rejected"} '.$this->auditCount('inbound_event.rejected'),
            '',
            '# HELP leadflow_duplicate_prevented_total Duplicate inbound events acknowledged without a second effect.',
            '# TYPE leadflow_duplicate_prevented_total counter',
            'leadflow_duplicate_prevented_total '.$this->auditCount('inbound_event.duplicate'),
            '',
            '# HELP leadflow_outbox_pending Pending outbox rows.',
            '# TYPE leadflow_outbox_pending gauge',
            'leadflow_outbox_pending '.OutboxEvent::query()->where('status', 'pending')->count(),
            '',
            '# HELP leadflow_outbox_failed Outbox rows that exhausted publishing attempts.',
            '# TYPE leadflow_outbox_failed gauge',
            'leadflow_outbox_failed '.OutboxEvent::query()->where('status', 'failed')->count(),
            '',
            '# HELP leadflow_outbox_oldest_pending_age_seconds Age of the oldest pending outbox row.',
            '# TYPE leadflow_outbox_oldest_pending_age_seconds gauge',
            'leadflow_outbox_oldest_pending_age_seconds '.$this->oldestPendingAge(),
            '',
            '# HELP leadflow_handoffs_total Handoffs by reason.',
            '# TYPE leadflow_handoffs_total counter',
        ];

        foreach (SalesHandoff::query()->select('reason', DB::raw('count(*) as total'))->groupBy('reason')->pluck('total', 'reason') as $reason => $total) {
            $lines[] = 'leadflow_handoffs_total{reason="'.$this->escape((string) $reason).'"} '.$total;
        }

        $lines[] = '';
        $lines[] = '# HELP leadflow_handoffs_open Open or claimed handoffs.';
        $lines[] = '# TYPE leadflow_handoffs_open gauge';
        $lines[] = 'leadflow_handoffs_open '.SalesHandoff::query()->whereIn('status', ['open', 'claimed'])->count();
        $lines[] = '';
        $lines[] = 'leadflow_handoffs_closed '.SalesHandoff::query()->where('status', 'closed')->count();
        $lines[] = '';

        [$latencies, $cost] = $this->decisionTelemetry();
        $lines[] = '# HELP leadflow_decision_latency_ms Decision latency quantiles (recent 500).';
        $lines[] = '# TYPE leadflow_decision_latency_ms gauge';
        $lines[] = 'leadflow_decision_latency_ms{quantile="0.5"} '.$this->quantile($latencies, 0.5);
        $lines[] = 'leadflow_decision_latency_ms{quantile="0.95"} '.$this->quantile($latencies, 0.95);
        $lines[] = '';
        $lines[] = '# HELP leadflow_ai_cost_usd_total Recorded provider cost when available.';
        $lines[] = '# TYPE leadflow_ai_cost_usd_total counter';
        $lines[] = 'leadflow_ai_cost_usd_total '.number_format($cost, 8, '.', '');
        $lines[] = '';
        $lines[] = '# HELP leadflow_decision_outcomes_total Decision outcomes by reason.';
        $lines[] = '# TYPE leadflow_decision_outcomes_total counter';

        $outcomes = DB::table('agent_decisions')
            ->select('outcome', 'reason', DB::raw('count(*) as total'))
            ->groupBy('outcome', 'reason')
            ->get();

        foreach ($outcomes as $row) {
            $row = (array) $row;
            $lines[] = sprintf(
                'leadflow_decision_outcomes_total{outcome="%s",reason="%s"} %d',
                $this->escape((string) ($row['outcome'] ?? '')),
                $this->escape((string) ($row['reason'] ?? '')),
                (int) ($row['total'] ?? 0),
            );
        }

        return implode("\n", $lines)."\n";
    }

    private function auditCount(string $action): int
    {
        return AuditEvent::query()->where('action', $action)->count();
    }

    private function oldestPendingAge(): int
    {
        $oldest = OutboxEvent::query()->where('status', 'pending')->min('created_at');

        return $oldest === null ? 0 : max(0, (int) now()->diffInSeconds($oldest));
    }

    /**
     * @return array{0: list<int>, 1: float}
     */
    private function decisionTelemetry(): array
    {
        $rows = AgentDecision::query()
            ->orderByDesc('created_at')
            ->limit(500)
            ->get(['latency_ms', 'usage']);

        $latencies = [];
        $cost = 0.0;

        foreach ($rows as $row) {
            if ($row->latency_ms !== null) {
                $latencies[] = (int) $row->latency_ms;
            }

            $usage = $row->usage ?? [];
            $cost += (float) ($usage['cost'] ?? 0);
        }

        sort($latencies);

        return [$latencies, $cost];
    }

    /** @param list<int> $values */
    private function quantile(array $values, float $q): int
    {
        if ($values === []) {
            return 0;
        }

        $index = (int) floor((count($values) - 1) * $q);

        return $values[$index];
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
    }
}
