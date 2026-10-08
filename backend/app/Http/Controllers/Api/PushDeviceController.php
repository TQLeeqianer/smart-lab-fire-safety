<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushDeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'in:android,ios'],
            'device_token' => ['required', 'string', 'max:4096'],
        ]);
        $hash = hash('sha256', $data['device_token']);
        $device = PushDevice::query()->updateOrCreate(
            ['token_hash' => $hash],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'],
                'device_token' => $data['device_token'],
                'is_active' => true,
                'last_seen_at' => now(),
            ],
        );

        return response()->json(['id' => $device->id, 'platform' => $device->platform, 'is_active' => $device->is_active], $device->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, PushDevice $pushDevice): JsonResponse
    {
        abort_unless($pushDevice->user_id === $request->user()->id, 403);
        $pushDevice->update(['is_active' => false]);

        return response()->json(null, 204);
    }
}
