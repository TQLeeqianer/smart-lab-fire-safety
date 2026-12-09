<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LossClaim;
use App\Services\LossClaimService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\HttpFoundation\Response;

/** The two files a claim produces: the purchase list (Excel) and the claim for the insurer (PDF). */
class LossClaimController extends Controller
{
    public function purchaseList(LossClaim $claim, LossClaimService $claims): Response
    {
        $name = 'purchase-list-'.str($claim->room?->name ?? 'room')->slug().'-'.$claim->id.'.xlsx';

        return response($claims->purchaseList($claim), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function pdf(LossClaim $claim, LossClaimService $claims): Response
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf.loss-claim', $claims->claimDocument($claim))->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="insurance-claim-'.$claim->id.'.pdf"',
        ]);
    }
}
