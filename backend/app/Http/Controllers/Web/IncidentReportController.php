<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Services\IncidentReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IncidentReportController extends Controller
{
    public function __invoke(Request $request, AlertEvent $alert, IncidentReport $report): Response
    {
        return response($report->pdf($alert, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.IncidentReport::filename($alert).'"',
        ]);
    }
}
