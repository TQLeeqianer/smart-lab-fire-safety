<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FireEquipmentCheck;
use App\Services\FireSafetyCompliance;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A printable checklist to hand a BOMBA officer: readiness, every piece of equipment and the last 3 months of checks. */
class FireSafetyReportController extends Controller
{
    public function __invoke(Request $request, FireSafetyCompliance $compliance): Response
    {
        $equipment = $compliance->equipment();
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.fire-safety-checklist', [
            'equipment' => $equipment,
            'summary' => $compliance->summary($equipment),
            'checks' => FireEquipmentCheck::query()->with(['asset.area', 'checker'])->where('checked_at', '>=', now()->subMonths(3))->latest('checked_at')->get(),
            'generatedAt' => now(),
            'generatedBy' => $request->user()?->full_name,
        ])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="fire-safety-checklist-'.now()->local()->format('Y-m-d').'.pdf"',
        ]);
    }
}
