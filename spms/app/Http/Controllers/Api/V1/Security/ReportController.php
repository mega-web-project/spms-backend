<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\GoodsItem;
use App\Models\VehicleMovement;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Totals for a period: "from" to "to", or the last "days" days (7 by default).
     * A plain date counts as the whole day. The "OnSite", "PendingCheckouts" and
     * "ActiveAlerts" figures are the situation now, whatever the period.
     */
    public function getStatistics(Request $request)
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:1|max:366',
            'from' => 'nullable|required_with:to|date',
            'to' => 'nullable|required_with:from|date|after_or_equal:from',
        ]);

        if (isset($validated['from'])) {
            $start = $this->moment($validated['from']);
            $end = $this->moment($validated['to'], endOfDay: true);
        } else {
            $start = now()->subDays((int) ($validated['days'] ?? 7));
            $end = now();
        }

        $onSite = Visit::where('status', 'checked_in')
            ->whereNull('checked_out_at')
            ->selectRaw('visit_type, COUNT(*) as total')
            ->groupBy('visit_type')
            ->pluck('total', 'visit_type');

        $checkedIn = Visit::whereBetween('checked_in_at', [$start, $end])
            ->selectRaw('visit_type, COUNT(*) as total')
            ->groupBy('visit_type')
            ->pluck('total', 'visit_type');

        $completed = Visit::whereBetween('checked_out_at', [$start, $end])
            ->get(['id', 'checked_in_at', 'checked_out_at']);

        $averageStay = $completed
            ->filter(fn (Visit $visit) => $visit->checked_in_at)
            ->avg(fn (Visit $visit) => $visit->checked_in_at->diffInMinutes($visit->checked_out_at));

        return response()->json([
            'VehiclesInPeriod' => (int) ($checkedIn['vehicles'] ?? 0),
            'VisitorsInPeriod' => (int) ($checkedIn['visitors'] ?? 0),
            'TotalCheckouts' => $completed->count(),
            'TotalGoodsItems' => GoodsItem::whereBetween('created_at', [$start, $end])->count(),
            'AverageStayMinutes' => $averageStay === null ? null : (int) round($averageStay),

            'VehiclesOnSite' => (int) ($onSite['vehicles'] ?? 0),
            'VisitorsOnSite' => (int) ($onSite['visitors'] ?? 0),
            'PendingCheckouts' => (int) $onSite->sum(),
            'CompanyVehiclesOut' => VehicleMovement::out()->count(),
            'ActiveAlerts' => Alert::active()->count(),
        ]);
    }

    private function moment(string $value, bool $endOfDay = false): Carbon
    {
        $moment = Carbon::parse($value)->setTimezone(config('app.timezone'));

        return $endOfDay && strlen($value) <= 10 ? $moment->endOfDay() : $moment;
    }
}
