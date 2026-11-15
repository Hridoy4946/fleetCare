<?php
namespace App\Services;
use App\Models\Vendor;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;
class VendorPerformanceService
{
    public function calculate(Vendor $vendor): array
    {
        $all = WorkOrder::where('vendor_id', (string) $vendor->getKey())->whereNotIn('status', [WorkOrder::STATUS_REJECTED, WorkOrder::STATUS_CANCELLED])->get();
        $done = $all->filter(fn ($w) => in_array($w->status, [WorkOrder::STATUS_COMPLETED, WorkOrder::STATUS_CLOSED], true));
        $dates = []; $invoices = []; $onTime = 0;
        foreach ($done as $w) {
            if ($w->scheduled_date && $w->completed_date) {
                $late = max(0, (int) $w->scheduled_date->copy()->startOfDay()->diffInDays($w->completed_date->copy()->startOfDay(), false));
                $dates[] = max(0, 100 - 10 * $late);
                if (!$late) $onTime++;
            }
            if ($w->estimated_cost !== null && $w->cost !== null) {
                $estimate = (float) $w->estimated_cost; $actual = (float) $w->cost;
                $invoices[] = $estimate > 0 ? max(0, 100 - abs($actual - $estimate) / $estimate * 100) : ($actual == 0 ? 100 : 0);
            }
        }
        $scores = ['completion' => $all->count() ? 100 * $done->count() / $all->count() : null,
            'on_time' => count($dates) ? array_sum($dates)/count($dates) : null,
            'invoice' => count($invoices) ? array_sum($invoices)/count($invoices) : null];
        $weights = config('vendor.performance_weights', ['completion'=>.3,'on_time'=>.4,'invoice'=>.3]);
        $sum = 0; $weight = 0;
        foreach ($scores as $key => $score) {
            $w = max(0, (float) ($weights[$key] ?? 0));
            if ($score !== null) { $sum += $score * $w; $weight += $w; }
        }
        return ['overall_score' => $done->count() && $weight > 0 ? round($sum/$weight, 1) : null,
            'is_rated' => $done->count() > 0 && $weight > 0, 'qualifying_jobs' => $done->count(),
            'completion' => ['score'=>$scores['completion'], 'completed_count'=>$done->count(), 'total_non_rejected'=>$all->count()],
            'on_time'=>['score'=>$scores['on_time'], 'qualifying_count'=>count($dates), 'on_time_count'=>$onTime],
            'invoice'=>['score'=>$scores['invoice'], 'qualifying_count'=>count($invoices)], 'weights'=>$weights];
    }
    public function getActiveVendorsWithScores(): Collection
    {
        return Vendor::active()->get()->map(function ($v) {
            $s = $this->calculate($v); $v->performance_score = $s['overall_score'];
            $v->is_rated = $s['is_rated']; $v->qualifying_jobs = $s['qualifying_jobs']; return $v;
        })->sortByDesc('performance_score')->values();
    }
}
