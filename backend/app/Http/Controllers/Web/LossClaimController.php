<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LossClaim;
use App\Services\LossClaimService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\HttpFoundation\Response;

/** The files a claim produces: the purchase list (Excel), the claim for the insurer (PDF) and the whole pack (zip). */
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
        return response($this->renderPdf($claim, $claims), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="insurance-claim-'.$claim->id.'.pdf"',
        ]);
    }

    /** The whole claim in one zip: the claim PDF, the purchase list, the photos and every paper uploaded. */
    public function pack(LossClaim $claim, LossClaimService $claims): Response
    {
        $bytes = $claims->pack($claim->load(['documents', 'items']), $this->renderPdf($claim, $claims));

        return response($bytes, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$claim->reference().'-claim-pack.zip"',
        ]);
    }

    private function renderPdf(LossClaim $claim, LossClaimService $claims): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf.loss-claim', $claims->claimDocument($claim))->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
