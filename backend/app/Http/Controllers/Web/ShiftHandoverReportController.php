<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ShiftHandover;
use Dompdf\Dompdf;
use Symfony\Component\HttpFoundation\Response;

/** The handover sheet as a PDF, to print or send to the next shift. */
class ShiftHandoverReportController extends Controller
{
    public function __invoke(ShiftHandover $handover): Response
    {
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.shift-handover', ['handover' => $handover->load('notesAuthor'), 's' => $handover->summary])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="shift-handover-'.$handover->ends_at->local()->format('Y-m-d-Hi').'.pdf"',
        ]);
    }
}
