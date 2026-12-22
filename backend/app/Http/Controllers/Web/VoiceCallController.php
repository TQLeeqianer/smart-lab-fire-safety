<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\TelegramBotSetting;
use App\Services\VoiceCall\CallToken;
use App\Services\VoiceCall\VoiceCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The AI call page (the same idea as BossBuddy's /call) and its turns. The page needs no login: the link carries a
 * signed token (CallToken) that says who is calling and about which alert.
 */
class VoiceCallController extends Controller
{
    /** About 4 MB: a 15-second phrase is far smaller. */
    private const MAX_AUDIO_KB = 4096;

    public function show(Request $request): View
    {
        $token = CallToken::verify($request->query('t'));
        $alert = $token?->alertId ? AlertEvent::query()->with('sensorNode.area')->find($token->alertId) : null;

        return view('call.show', [
            'token' => $token ? (string) $request->query('t') : null,
            'mode' => $token?->mode,
            'alert' => $alert,
            'room' => $alert?->sensorNode?->area?->name ?? $alert?->sensorNode?->location,
            'groq' => (bool) TelegramBotSetting::query()->active()->latest('id')->first()?->groq_api_key,
        ]);
    }

    public function turn(Request $request, VoiceCallService $calls): JsonResponse
    {
        $request->validate([
            't' => ['required', 'string', 'max:600'],
            'text' => ['nullable', 'string', 'max:500'],
            'audio' => ['nullable', 'file', 'max:'.self::MAX_AUDIO_KB],
            'history' => ['nullable', 'string', 'max:20000'],
            'lang' => ['nullable', 'in:en,zh,ms'],
        ]);
        $token = CallToken::verify($request->input('t'));
        if (! $token) {
            return response()->json(['error' => 'This call link has expired. Open it again from SafeLab.'], 401);
        }
        $history = json_decode((string) $request->input('history', '[]'), true);
        $result = $calls->turn($token, $request->boolean('start'), $request->input('text'), $request->file('audio'), is_array($history) ? array_values(array_filter($history, 'is_array')) : [], $request->input('lang'));
        $status = $result['status'];
        unset($result['status']);

        return response()->json($result, $status, ['Cache-Control' => 'no-store']);
    }
}
