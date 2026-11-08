<?php

namespace App\Services;

use App\Models\Vendor;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;

/** Explainable score: 40% quality, 30% on-time delivery, 30% invoice accuracy. */
class VendorScoreService
{
    public static function metricsForJob(WorkOrder $order): array
    {
        $quality = $order->quality_rating ? min(100, max(0, ((int) $order->quality_rating) * 20)) : null;
        $onTime = $order->completed_date && $order->promised_completion_date
            ? (Carbon::parse($order->completed_date)->startOfDay()->lte(Carbon::parse($order->promised_completion_date)->startOfDay()) ? 100 : 0)
            : null;
        $estimated = (float) ($order->estimated_cost ?? 0);
        $invoice = $estimated > 0 && $order->cost !== null
            ? max(0.0, 100 - abs(((float) $order->cost - $estimated) / $estimated) * 100)
            : null;

        return ['quality' => $quality, 'on_time' => $onTime, 'invoice_accuracy' => $invoice];
    }

    public static function weightedScore(array $metrics): ?float
    {
        $weights = ['quality' => .4, 'on_time' => .3, 'invoice_accuracy' => .3];
        $numerator = $denominator = 0.0;
        foreach ($weights as $key => $weight) {
            if (($metrics[$key] ?? null) !== null) {
                $numerator += (float) $metrics[$key] * $weight;
                $denominator += $weight;
            }
        }
        return $denominator > 0 ? round($numerator / $denominator, 1) : null;
    }

    public function refresh(Vendor $vendor): void
    {
        $completed = WorkOrder::where('vendor_id', (string) $vendor->getKey())
            ->whereIn('status', [WorkOrder::STATUS_COMPLETED, WorkOrder::STATUS_CLOSED])
            ->get();

        $jobs = $completed->map(function (WorkOrder $order) {
            $metrics = self::metricsForJob($order);
            $turnaroundStart = $order->started_at ?: $order->created_at;
            $turnaround = $order->completed_date && $turnaroundStart
                ? max(0, Carbon::parse($turnaroundStart)->diffInDays(Carbon::parse($order->completed_date)))
                : null;
            return ['score' => self::weightedScore($metrics), 'turnaround' => $turnaround] + $metrics;
        });
        $nonNullAverage = fn (string $field) => $jobs->pluck($field)->filter(fn ($value) => $value !== null)->avg();

        $vendor->update([
            'jobs_completed' => $completed->count(),
            'score' => $nonNullAverage('score') === null ? null : round($nonNullAverage('score'), 1),
            'avg_turnaround_days' => $nonNullAverage('turnaround') === null ? null : round($nonNullAverage('turnaround'), 1),
            'on_time_percent' => $nonNullAverage('on_time') === null ? null : round($nonNullAverage('on_time'), 1),
            'invoice_accuracy_percent' => $nonNullAverage('invoice_accuracy') === null ? null : round($nonNullAverage('invoice_accuracy'), 1),
        ]);
    }
}
