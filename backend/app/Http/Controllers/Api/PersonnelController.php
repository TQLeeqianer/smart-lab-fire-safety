<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class PersonnelController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => User::query()
                ->select([
                    'id',
                    'full_name',
                    'role_id',
                    'staff_id',
                    'email',
                    'phone_number',
                    'department',
                    'job_title',
                ])
                ->with('role:id,role_name')
                ->dutyEligible()
                ->orderBy('full_name')
                ->get(),
        ]);
    }
}
