<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Services\LobbyScreen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/** The full-screen page for a TV in a building's lobby. It needs no login; the link is signed so it cannot be guessed. */
class LobbyController extends Controller
{
    public function show(Request $request, Building $building, LobbyScreen $screen): View
    {
        // The page asks for just its contents every few seconds instead of reloading.
        return view($request->hasHeader('X-Lobby-Refresh') ? 'lobby.board' : 'lobby.screen', $screen->for($building));
    }

    /** The lobby link for a building, relative so it works whichever address the TV uses to reach the server. */
    public static function link(Building $building): string
    {
        return url(URL::signedRoute('lobby.show', $building, absolute: false));
    }
}
