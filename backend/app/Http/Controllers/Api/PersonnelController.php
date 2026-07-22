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
                ->with('role')
                ->where('user_status', 'Active')
                ->orderBy('full_name')
                ->get(),
        ]);
    }
}
