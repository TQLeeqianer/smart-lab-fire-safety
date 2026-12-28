<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertEventResource;
use App\Models\AlertEvent;
use App\Models\User;
use App\Services\AlertBriefing;
use App\Services\AlertConfidence;
use App\Services\AlertDelivery;
use App\Services\AlertLifecycleService;
use App\Services\HotWorkService;
use App\Services\RoomSignInService;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AlertController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'pagination' => ['nullable', 'in:page,cursor'],
            'cursor' => ['nullable', 'string'],
            'open' => ['nullable', 'boolean'],
        ]);

        $query = AlertEvent::query()
            ->with(['sensorNode', 'triggerReading', 'acknowledgements.user', 'resolver', 'assetSnapshots'])
            ->when($request->boolean('open'), fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged']))
            ->orderByDesc('triggered_at')
            ->orderByDesc('id');
        if (($data['pagination'] ?? 'page') === 'cursor') {
            $alerts = $query->cursorPaginate($data['per_page'] ?? 20);
            $this->noteShown($alerts->items(), $request);

            return response()->json([
                'data' => AlertEventResource::collection($alerts->items())->resolve(),
                'meta' => [
                    'per_page' => $alerts->perPage(),
                    'has_more' => $alerts->hasMorePages(),
                    'next_cursor' => $alerts->nextCursor()?->encode(),
                    'previous_cursor' => $alerts->previousCursor()?->encode(),
                ],
            ]);
        }
        $alerts = $query->paginate($data['per_page'] ?? 50);
        $this->noteShown($alerts->items(), $request);

        return response()->json([
            'data' => AlertEventResource::collection($alerts->items())->resolve(),
            'meta' => [
                'current_page' => $alerts->currentPage(),
                'last_page' => $alerts->lastPage(),
                'per_page' => $alerts->perPage(),
                'total' => $alerts->total(),
                'has_more' => $alerts->hasMorePages(),
            ],
        ]);
    }

    /**
     * Remember when each open alert first reached this person's app, for the response times in Reports.
     *
     * @param  array<int, AlertEvent>  $alerts
     */
    private function noteShown(array $alerts, Request $request): void
    {
        $open = collect($alerts)->filter(fn (AlertEvent $alert) => in_array($alert->alert_status, ['New', 'Acknowledged'], true))->pluck('id');
        AlertDelivery::shown($open, $request->user()->id, AlertDelivery::APP);
    }

    public function show(Request $request, AlertEvent $alertEvent): JsonResponse
    {
        $receipt = $alertEvent->receipts()->firstOrCreate(
            ['user_id' => $request->user()->id, 'channel' => 'mobile'],
            ['opened_at' => now()],
        );
        if ($receipt->opened_at === null) {
            $receipt->update(['opened_at' => now()]);
        }
        $data = (new AlertEventResource($alertEvent->load([
            'sensorNode', 'triggerReading', 'resolver', 'assetSnapshots',
            'acknowledgements.user',
            'notifications',
        ])))->resolve();
        $data['read_receipt'] = ['opened_at' => $receipt->fresh()->opened_at?->toIso8601String()];
        $data['briefing'] = $this->briefing($alertEvent, $request->user());

        return response()->json($data);
    }

    /**
     * What the web alert page shows beside the alert, so the phone can show the same: how far the response
     * has got, how sure the alarm is, how to fight the fire, who is in the room and any hot work there.
     *
     * @return array<string, mixed>
     */
    private function briefing(AlertEvent $alert, User $user): array
    {
        $briefing = app(AlertBriefing::class)->for($alert, $user);
        $iso = fn ($at) => $at ? Carbon::parse($at)->toIso8601String() : null;
        $permit = app(HotWorkService::class)->forAlert($alert);

        return [
            'room' => $briefing['room']?->name,
            'building' => $briefing['building']?->name,
            'steps' => collect($briefing['steps'])->map(fn (array $step) => [...$step, 'at' => $iso($step['at'])])->all(),
            'escalation' => [...$briefing['escalation'], 'at' => $iso($briefing['escalation']['at'])],
            'confidence' => app(AlertConfidence::class)->for($alert),
            'trend' => $briefing['trend'],
            'readings' => $briefing['readings'],
            'advice' => $briefing['advice'],
            'at_risk' => [
                'recorded' => $briefing['atRisk']['recorded'],
                'total' => $briefing['atRisk']['total'],
                'items' => collect($briefing['atRisk']['items'])->map(fn (array $item) => collect($item)->except('position')->all())->all(),
            ],
            'people_inside' => app(RoomSignInService::class)->atAlert($alert)->map(fn (array $person) => [
                'name' => $person['name'],
                'since' => $iso($person['since']),
                'left' => $iso($person['left']),
                'came_later' => $person['cameLater'],
            ])->values()->all(),
            'hot_work' => $permit ? [
                'work' => $permit->work,
                'done_by' => $permit->done_by,
                'issued_by' => $permit->issuer?->full_name,
                'starts_at' => $iso($permit->starts_at),
                'ends_at' => $iso($permit->ends_at),
            ] : null,
            'responders' => $briefing['responders']->map(fn ($ack) => ['name' => $ack->user?->full_name, 'at' => $iso($ack->acknowledged_at)])->values()->all(),
            'notified' => $briefing['notified']->all(),
            'opened' => $briefing['opened']->all(),
            // The phone shows the close buttons only to people allowed to use them.
            'can_close' => $user->hasPermission('alert.resolve'),
        ];
    }

    /** The AI call link for this alert (talk to SafeLab AI by voice), on the address the phone uses to reach SafeLab. */
    public function callLink(Request $request, AlertEvent $alertEvent): JsonResponse
    {
        return response()->json([
            'url' => $request->getSchemeAndHttpHost().'/call?t='.CallToken::staff($alertEvent->id, $request->user()->id)->sign(),
            'brigade_contact' => BrigadeCaller::contact()?->brigade_name ?: (BrigadeCaller::contact() ? 'the fire brigade contact' : null),
            'brigade_called_at' => BrigadeCaller::lastCall($alertEvent)?->toIso8601String(),
        ]);
    }

    /** "Call Bomba" from the app: SafeLab AI rings the fire brigade contact and reports this fire when they answer. */
    public function callBrigade(Request $request, AlertEvent $alertEvent, BrigadeCaller $caller): JsonResponse
    {
        $result = $caller->call($alertEvent, $request->user());

        return response()->json([
            ...$result,
            'url' => $request->getSchemeAndHttpHost().'/call?t='.CallToken::brigade($alertEvent->id)->sign(),
        ], $result['ok'] ? 200 : 422);
    }

    public function acknowledge(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $alert = $lifecycle->acknowledge($alertEvent, $request->user(), $data['remarks'] ?? null)
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'notifications']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }

    public function resolve(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'resolution_type' => ['required', 'in:Resolved,False Alarm'],
            // Closing from the phone always says how it ended, so the record shows why the alert was closed.
            'remarks' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $alert = $lifecycle->resolve($alertEvent, $request->user(), $data['resolution_type'], $data['remarks'])
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'resolver', 'acknowledgements.user']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }

    public function updateRemarks(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        $alert = $lifecycle->updateRemarks($alertEvent, $request->user(), $data['remarks'])
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'notifications']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }
}
