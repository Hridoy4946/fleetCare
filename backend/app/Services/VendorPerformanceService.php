<?php

namespace App\Services;

use App\Models\Vendor;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * VendorPerformanceService
 *
 * Feature 3: Third-Party Vendor & Repair Shop Directory with Performance Scoring
 * Student: Projukti Sinha (23301518)
 *
 * ═══════════════════════════════════════════════════════════════════════════════
 * PERFORMANCE SCORING FORMULA — DOCUMENTATION
 * ═══════════════════════════════════════════════════════════════════════════════
 *
 * OVERVIEW:
 * The vendor performance score is a weighted composite of three components,
 * producing a value between 0 and 100. Only work orders with status "Completed"
 * are included in the calculation.
 *
 * MINIMUM QUALIFYING RECORDS:
 * At least 1 completed work order is required. If no completed work orders
 * exist, the vendor is shown as "Not Rated".
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * COMPONENT 1: Completion Rate Score (Weight: 30%)
 * ─────────────────────────────────────────────────────────────────────────────
 * Measures: Ratio of completed work orders to all non-rejected work orders
 *           assigned to this vendor.
 *
 * Formula:
 *   completion_ratio = completed_count / total_non_rejected_count
 *   completion_score = completion_ratio × 100
 *
 * Example: 8 completed out of 10 total → 80/100 → contributes 80 × 0.30 = 24
 *
 * Edge case: If total_non_rejected_count = 0, score defaults to 0.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * COMPONENT 2: On-Time Delivery Score (Weight: 40%)
 * ─────────────────────────────────────────────────────────────────────────────
 * Measures: How often the vendor completes work by the scheduled date.
 *
 * For each completed work order that has BOTH scheduled_date and completed_date:
 *   - If completed_date <= scheduled_date: on_time = true (100 points)
 *   - If completed_date > scheduled_date:
 *       days_late = completed_date - scheduled_date (in days)
 *       penalty = min(days_late × 10, 100)
 *       per_order_score = max(100 - penalty, 0)
 *
 * Formula:
 *   on_time_score = average of per_order_scores across qualifying orders
 *
 * Example: 3 orders: on-time(100), 2 days late(80), 5 days late(50)
 *          → average = (100+80+50)/3 = 76.67
 *          → contributes 76.67 × 0.40 = 30.67
 *
 * Missing data: Work orders missing scheduled_date OR completed_date are
 * excluded from this component. If no qualifying orders exist, this
 * component scores 100 (benefit of the doubt).
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * COMPONENT 3: Invoice Accuracy Score (Weight: 30%)
 * ─────────────────────────────────────────────────────────────────────────────
 * Measures: How close actual cost (labor + parts) is to the estimated cost
 *           (labor_cost field as submitted initially, before recalculation).
 *
 * For each completed work order that has BOTH cost > 0 AND labor_cost is set:
 *   estimated = labor_cost (initial estimate)
 *   actual = cost (final computed total)
 *
 *   If estimated > 0:
 *     deviation = |actual - estimated| / estimated
 *     per_order_score = max(100 - (deviation × 100), 0)
 *   Else:
 *     per_order_score = 100 (no estimate to compare)
 *
 * Formula:
 *   invoice_score = average of per_order_scores across qualifying orders
 *
 * Example: Estimated 5000, Actual 5500 → deviation = 0.10 → score = 90
 *          Estimated 3000, Actual 4500 → deviation = 0.50 → score = 50
 *          → average = (90+50)/2 = 70 → contributes 70 × 0.30 = 21
 *
 * Missing data: Work orders where cost = 0 or cost is null are excluded.
 * If no qualifying orders exist, this component scores 100.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * FINAL SCORE:
 *   total = (completion_score × W1) + (on_time_score × W2) + (invoice_score × W3)
 *   clamped to [0, 100]
 *
 * DEFAULT WEIGHTS:  W1 = 0.30, W2 = 0.40, W3 = 0.30
 * Weights are configurable via config('vendor.performance_weights').
 *
 * RECALCULATION:
 * Scores are calculated on-demand (not persisted) each time the vendor
 * detail page is loaded or the vendor list is retrieved with scores.
 * This ensures scores always reflect the latest work-order data.
 * ═══════════════════════════════════════════════════════════════════════════════
 */
class VendorPerformanceService
{
    protected float $weightCompletion;
    protected float $weightOnTime;
    protected float $weightInvoice;

    public function __construct()
    {
        $weights = config('vendor.performance_weights', []);

        $this->weightCompletion = (float) ($weights['completion'] ?? 0.30);
        $this->weightOnTime     = (float) ($weights['on_time']    ?? 0.40);
        $this->weightInvoice    = (float) ($weights['invoice']    ?? 0.30);
    }

    /**
     * Calculate the complete performance report for a vendor.
     *
     * @return array{
     *   overall_score: float|null,
     *   is_rated: bool,
     *   qualifying_jobs: int,
     *   completion: array,
     *   on_time: array,
     *   invoice: array,
     *   weights: array
     * }
     */
    public function calculate(Vendor $vendor): array
    {
        $allOrders = WorkOrder::where('vendor_id', (string) $vendor->getKey())->get();

        $completedOrders = $allOrders->filter(
            fn ($wo) => in_array($wo->status, [
                WorkOrder::STATUS_COMPLETED,
                WorkOrder::STATUS_CLOSED,
            ], true)
        );
        $qualifyingCount = $completedOrders->count();

        // Not Rated if no completed work orders
        if ($qualifyingCount === 0) {
            return $this->notRatedResult();
        }

        // Non-rejected orders for completion ratio
        $nonRejected = $allOrders->filter(fn ($wo) => $wo->status !== WorkOrder::STATUS_REJECTED);

        // Component 1: Completion Rate
        $completionResult = $this->calculateCompletion($completedOrders, $nonRejected);

        // Component 2: On-Time Delivery
        $onTimeResult = $this->calculateOnTime($completedOrders);

        // Component 3: Invoice Accuracy
        $invoiceResult = $this->calculateInvoice($completedOrders);

        // Final weighted score
        $overall = ($completionResult['score'] * $this->weightCompletion)
                 + ($onTimeResult['score']     * $this->weightOnTime)
                 + ($invoiceResult['score']    * $this->weightInvoice);

        // Clamp to [0, 100]
        $overall = max(0, min(100, round($overall, 1)));

        return [
            'overall_score'   => $overall,
            'is_rated'        => true,
            'qualifying_jobs' => $qualifyingCount,
            'completion'      => $completionResult,
            'on_time'         => $onTimeResult,
            'invoice'         => $invoiceResult,
            'weights'         => [
                'completion' => $this->weightCompletion,
                'on_time'    => $this->weightOnTime,
                'invoice'    => $this->weightInvoice,
            ],
        ];
    }

    /**
     * Retrieve active vendors with their scores, sorted by score descending.
     * Useful for vendor-selection dropdowns in work order forms.
     */
    public function getActiveVendorsWithScores(): Collection
    {
        $vendors = Vendor::active()->orderBy('business_name')->get();

        return $vendors->map(function (Vendor $vendor) {
            $performance = $this->calculate($vendor);
            $vendor->performance_score = $performance['overall_score'];
            $vendor->is_rated = $performance['is_rated'];
            $vendor->qualifying_jobs = $performance['qualifying_jobs'];
            return $vendor;
        })->sortByDesc('performance_score')->values();
    }

    // -----------------------------------------------------------------------
    // Component Calculations
    // -----------------------------------------------------------------------

    protected function calculateCompletion(Collection $completed, Collection $nonRejected): array
    {
        $totalNonRejected = $nonRejected->count();

        if ($totalNonRejected === 0) {
            return [
                'score'              => 0,
                'completed_count'    => 0,
                'total_non_rejected' => 0,
                'ratio'              => 0,
            ];
        }

        $ratio = $completed->count() / $totalNonRejected;

        return [
            'score'              => round($ratio * 100, 1),
            'completed_count'    => $completed->count(),
            'total_non_rejected' => $totalNonRejected,
            'ratio'              => round($ratio, 4),
        ];
    }

    protected function calculateOnTime(Collection $completed): array
    {
        $qualifying = $completed->filter(function ($wo) {
            return $wo->scheduled_date !== null && $wo->completed_date !== null;
        });

        if ($qualifying->isEmpty()) {
            return [
                'score'            => 100,
                'qualifying_count' => 0,
                'on_time_count'    => 0,
                'avg_days_late'    => 0,
                'note'             => 'No date-qualified orders; defaulting to 100.',
            ];
        }

        $scores = [];
        $onTimeCount = 0;
        $totalDaysLate = 0;
        $lateCount = 0;

        foreach ($qualifying as $wo) {
            $scheduled = $wo->scheduled_date;
            $completedDate = $wo->completed_date;

            if ($completedDate->lte($scheduled)) {
                $scores[] = 100;
                $onTimeCount++;
            } else {
                $daysLate = (int) $scheduled->diffInDays($completedDate, true);
                $penalty = min($daysLate * 10, 100);
                $scores[] = max(100 - $penalty, 0);
                $totalDaysLate += $daysLate;
                $lateCount++;
            }
        }

        $avgScore = count($scores) > 0 ? array_sum($scores) / count($scores) : 100;

        return [
            'score'            => round($avgScore, 1),
            'qualifying_count' => $qualifying->count(),
            'on_time_count'    => $onTimeCount,
            'late_count'       => $lateCount,
            'avg_days_late'    => $lateCount > 0 ? round($totalDaysLate / $lateCount, 1) : 0,
        ];
    }

    protected function calculateInvoice(Collection $completed): array
    {
        $qualifying = $completed->filter(function ($wo) {
            return $wo->cost !== null && $wo->cost > 0 && $wo->labor_cost !== null && $wo->labor_cost > 0;
        });

        if ($qualifying->isEmpty()) {
            return [
                'score'            => 100,
                'qualifying_count' => 0,
                'avg_deviation'    => 0,
                'note'             => 'No invoice-qualified orders; defaulting to 100.',
            ];
        }

        $scores = [];
        $totalDeviation = 0;

        foreach ($qualifying as $wo) {
            $estimated = (float) $wo->labor_cost;
            $actual = (float) $wo->cost;

            if ($estimated > 0) {
                $deviation = abs($actual - $estimated) / $estimated;
                $scores[] = max(100 - ($deviation * 100), 0);
                $totalDeviation += $deviation;
            } else {
                $scores[] = 100;
            }
        }

        $avgScore = count($scores) > 0 ? array_sum($scores) / count($scores) : 100;

        return [
            'score'            => round($avgScore, 1),
            'qualifying_count' => $qualifying->count(),
            'avg_deviation'    => $qualifying->count() > 0 ? round($totalDeviation / $qualifying->count() * 100, 1) : 0,
        ];
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    protected function notRatedResult(): array
    {
        return [
            'overall_score'   => null,
            'is_rated'        => false,
            'qualifying_jobs' => 0,
            'completion'      => ['score' => 0, 'completed_count' => 0, 'total_non_rejected' => 0, 'ratio' => 0],
            'on_time'         => ['score' => 0, 'qualifying_count' => 0, 'on_time_count' => 0, 'avg_days_late' => 0],
            'invoice'         => ['score' => 0, 'qualifying_count' => 0, 'avg_deviation' => 0],
            'weights'         => [
                'completion' => $this->weightCompletion,
                'on_time'    => $this->weightOnTime,
                'invoice'    => $this->weightInvoice,
            ],
        ];
    }
}
