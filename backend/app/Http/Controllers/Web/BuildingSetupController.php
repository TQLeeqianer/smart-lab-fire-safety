<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Services\BuildingSetupProgress;
use App\Support\RoomLinks;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A guided path through the existing setup tools, one building at a time. */
class BuildingSetupController extends Controller
{
    public function index(BuildingSetupProgress $progress): View
    {
        $buildings = Building::query()->inUse()->orderBy('name')->get()
            ->map(fn (Building $building) => ['building' => $building, 'progress' => $progress->for($building, auth()->user())]);

        return view('admin.setup', ['buildings' => $buildings]);
    }

    public function show(Request $request, Building $building, BuildingSetupProgress $progress): View
    {
        $setup = $progress->for($building, $request->user());
        $steps = BuildingSetupProgress::STEPS;
        $firstOpen = collect($steps)->first(fn (string $step) => ! $setup['steps'][$step]['done']) ?? 'publish';
        $step = in_array($request->query('step'), $steps, true) ? $request->query('step') : $firstOpen;
        $index = array_search($step, $steps, true);

        return view('admin.building-setup', [
            'building' => $building,
            'setup' => $setup,
            'step' => $step,
            'number' => $index + 1,
            'previous' => $steps[$index - 1] ?? null,
            'next' => $steps[$index + 1] ?? null,
            'roomLinks' => RoomLinks::for($request->user()),
        ]);
    }
}
