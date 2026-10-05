<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SafetyDrillTaskResource;
use App\Models\SafetyDrillTask;
use App\Models\User;
use App\Services\SafetyDrillTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SafetyDrillTaskController extends Controller
{
    public function update(
        Request $request,
        SafetyDrillTask $safetyDrillTask,
        SafetyDrillTaskService $service,
    ): JsonResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in([
                SafetyDrillTask::STATUS_IN_PROGRESS,
                SafetyDrillTask::STATUS_COMPLETED,
                SafetyDrillTask::STATUS_SKIPPED,
                SafetyDrillTask::STATUS_UNABLE,
            ])],
            'note' => ['nullable', 'string', 'max:4000'],
            'expected_version' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $task = $service->transition(
                $safetyDrillTask,
                $data['status'],
                $request->user(),
                $data['note'] ?? null,
                $data['expected_version'],
            );
        } catch (ConflictHttpException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'task' => (new SafetyDrillTaskResource(
                    $safetyDrillTask->fresh(['assignee.role', 'drill'])
                ))->resolve($request),
            ], 409);
        }

        return response()->json((new SafetyDrillTaskResource($task))->resolve($request));
    }

    public function assign(
        Request $request,
        SafetyDrillTask $safetyDrillTask,
        SafetyDrillTaskService $service,
    ): JsonResponse {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'expected_version' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $task = $service->assign(
                $safetyDrillTask,
                User::query()->with('role.permissions')->findOrFail($data['user_id']),
                $request->user(),
                $data['expected_version'],
            );
        } catch (ConflictHttpException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'task' => (new SafetyDrillTaskResource(
                    $safetyDrillTask->fresh(['assignee.role', 'drill'])
                ))->resolve($request),
            ], 409);
        }

        return response()->json((new SafetyDrillTaskResource($task))->resolve($request));
    }
}
