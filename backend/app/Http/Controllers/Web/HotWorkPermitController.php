<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\HotWorkPermit;
use App\Services\HotWorkService;
use Dompdf\Dompdf;
use Symfony\Component\HttpFoundation\Response;

/** The permit printed to keep at the work area, with the precautions and a fire watch sign-off box. */
class HotWorkPermitController extends Controller
{
    public function __invoke(HotWorkPermit $permit): Response
    {
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.hot-work-permit', ['permit' => $permit->load(['room', 'issuer', 'signer']), 'precautions' => HotWorkService::PRECAUTIONS])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="hot-work-permit-'.$permit->id.'.pdf"',
        ]);
    }
}
