<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Services\FireBrigadeInfo;
use App\Support\QrCode;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page the fire brigade opens by scanning the code at a building's entrance, its poster and a printable copy.
 * The page needs no login; the link is signed so it cannot be guessed.
 */
class FireBrigadeController extends Controller
{
    public function show(Request $request, Building $building, FireBrigadeInfo $info): View
    {
        // The page asks for just its contents every few seconds instead of reloading.
        return view($request->hasHeader('X-Brigade-Refresh') ? 'fire-brigade.body' : 'fire-brigade.show', $info->for($building));
    }

    public function poster(Request $request, Building $building): View
    {
        $url = self::link($building, $request->getSchemeAndHttpHost());

        return view('fire-brigade.poster', [
            'building' => $building,
            'url' => $url,
            'qr' => QrCode::svg($url),
            'localOnly' => in_array($request->getHost(), ['127.0.0.1', 'localhost', '::1'], true),
        ]);
    }

    public function pdf(Building $building, FireBrigadeInfo $info): Response
    {
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.fire-brigade', $info->for($building))->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="fire-brigade-'.str($building->code ?: $building->id)->slug().'.pdf"',
        ]);
    }

    /** The page's link. The signature covers only the path, so it works whichever address phones use to reach the server. */
    public static function link(Building $building, ?string $base = null): string
    {
        return rtrim($base ?? url('/'), '/').URL::signedRoute('fire-brigade.show', $building, absolute: false);
    }
}
