<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationRecipient;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationRecipientController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(NotificationRecipient::query()->with('user')->orderBy('display_name')->get());
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $recipient = NotificationRecipient::query()->create($this->data($request));
        $activityLogger->record('notification_recipient.created', $recipient, ['minimum_severity' => $recipient->minimum_severity]);

        return response()->json($recipient, 201);
    }

    public function update(Request $request, NotificationRecipient $notificationRecipient, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->data($request, true);
        $notificationRecipient->update($data);
        $activityLogger->record('notification_recipient.updated', $notificationRecipient, [
            'fields' => array_values(array_diff(array_keys($data), ['telegram_chat_id'])),
        ]);

        return response()->json($notificationRecipient->fresh());
    }

    public function destroy(NotificationRecipient $notificationRecipient, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('notification_recipient.deleted', $notificationRecipient, ['display_name' => $notificationRecipient->display_name]);
        $notificationRecipient->delete();

        return response()->json(status: 204);
    }

    private function data(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'user_id' => [$partial ? 'sometimes' : 'nullable', 'nullable', 'exists:users,id'],
            'display_name' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'telegram_chat_id' => [$partial ? 'sometimes' : 'required', 'string', 'max:100'],
            'minimum_severity' => [$partial ? 'sometimes' : 'required', 'in:Low,Warning,High,Critical'],
            'receive_escalations_only' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
