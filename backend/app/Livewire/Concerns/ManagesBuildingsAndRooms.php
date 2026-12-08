<?php

namespace App\Livewire\Concerns;

use App\Models\Area;
use App\Models\Building;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * The building and room forms, shared by the Places page, each building's page
 * and the old Operations page so they all save the same way. A component that
 * works inside one building returns its id from scopedBuildingId(); rooms are
 * then always saved to that building and only its rooms can be edited.
 */
trait ManagesBuildingsAndRooms
{
    public ?int $buildingId = null;

    public ?int $buildingEditId = null;

    public string $buildingCode = '';

    public string $buildingName = '';

    public string $buildingAddress = '';

    public string $buildingStatus = 'Active';

    public ?int $areaId = null;

    public string $areaName = '';

    public string $areaType = 'Laboratory';

    public string $areaFloor = '';

    public string $areaRoomCode = '';

    public string $areaStatus = 'Active';

    protected function scopedBuildingId(): ?int
    {
        return null;
    }

    protected function authorizePlaceManagement(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
    }

    public function saveBuilding(ActivityLogger $logger): void
    {
        $this->storeBuilding($logger);
    }

    protected function storeBuilding(ActivityLogger $logger): Building
    {
        $this->authorizePlaceManagement();
        $data = $this->validate([
            'buildingCode' => ['required', 'string', 'max:50', Rule::unique('buildings', 'code')->ignore($this->buildingEditId)],
            'buildingName' => ['required', 'string', 'max:255', Rule::unique('buildings', 'name')->ignore($this->buildingEditId)],
            'buildingAddress' => ['nullable', 'string', 'max:255'],
            'buildingStatus' => ['required', 'in:Active,Inactive'],
        ]);
        $attributes = [
            'code' => strtoupper($data['buildingCode']),
            'name' => $data['buildingName'],
            'address_or_block' => $data['buildingAddress'] ?: null,
            'status' => $data['buildingStatus'],
        ];
        $editing = $this->buildingEditId !== null;
        $before = $editing ? Building::query()->findOrFail($this->buildingEditId)->only(array_keys($attributes)) : null;
        $building = $editing
            ? tap(Building::query()->findOrFail($this->buildingEditId))->update($attributes)
            : Building::query()->create($attributes);

        $logger->record($editing ? 'building.updated' : 'building.created', $building, [
            'before' => $before,
            'after' => $building->only(array_keys($attributes)),
        ]);
        $this->reset('buildingEditId', 'buildingCode', 'buildingName', 'buildingAddress');
        $this->buildingStatus = 'Active';
        $this->successMessage = $editing ? 'Building updated.' : 'Building created.';

        return $building;
    }

    public function editBuilding(int $id): void
    {
        $this->authorizePlaceManagement();
        $building = Building::query()->findOrFail($this->scopedBuildingId() ?? $id);
        $this->buildingEditId = $building->id;
        $this->buildingCode = $building->code;
        $this->buildingName = $building->name;
        $this->buildingAddress = $building->address_or_block ?? '';
        $this->buildingStatus = $building->status;
    }

    public function cancelBuildingEdit(): void
    {
        $this->reset('buildingEditId', 'buildingCode', 'buildingName', 'buildingAddress');
        $this->buildingStatus = 'Active';
        $this->resetValidation(['buildingCode', 'buildingName', 'buildingAddress']);
    }

    public function deactivateBuilding(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $building = Building::query()->findOrFail($id);
        $building->update(['status' => 'Inactive']);
        $logger->record('building.deactivated', $building, ['code' => $building->code]);
        $this->successMessage = 'Building deactivated. Its rooms and history were retained.';
    }

    public function saveArea(ActivityLogger $logger): void
    {
        $this->storeArea($logger);
    }

    protected function storeArea(ActivityLogger $logger): Area
    {
        $this->authorizePlaceManagement();
        if ($this->scopedBuildingId() !== null) {
            $this->buildingId = $this->scopedBuildingId();
        }
        $data = $this->validate([
            'buildingId' => ['required', 'exists:buildings,id'],
            'areaName' => ['required', 'string', 'max:255'],
            'areaType' => ['required', 'in:Laboratory,Storage,Server Room,Workshop,Other'],
            'areaFloor' => ['required', 'string', 'max:100'],
            'areaRoomCode' => [
                'required',
                'string',
                'max:100',
                Rule::unique('areas', 'room_code')->where('building_id', $this->buildingId)->ignore($this->areaId),
            ],
            'areaStatus' => ['required', 'in:Active,Restricted,Inactive'],
        ]);
        $building = Building::query()->findOrFail($data['buildingId']);
        $roomCode = strtoupper(trim($data['areaRoomCode']));
        $current = $this->areaId ? $this->manageableRooms()->findOrFail($this->areaId) : null;
        // The system code is made from the building and room codes, so nobody has to invent a second code. It only changes when one of those changes.
        $code = $current && $current->building_id === $building->id && $current->room_code === $roomCode ? $current->code : $this->systemCodeFor($building, $roomCode);
        $attributes = ['building_id' => $building->id, 'code' => $code, 'name' => $data['areaName'], 'area_type' => $data['areaType'], 'building' => $building->name, 'floor' => trim($data['areaFloor']), 'room_code' => $roomCode, 'status' => $data['areaStatus']];
        $editing = $current !== null;
        $before = $current?->only(array_keys($attributes));
        $area = $editing ? tap($current)->update($attributes) : Area::query()->create($attributes);
        $logger->record($editing ? 'room.updated' : 'room.created', $area, ['room_id' => $area->id, 'before' => $before, 'after' => $area->only(array_keys($attributes))]);
        // Keep the floor for the next room: rooms are usually added one floor at a time.
        $keepFloor = $this->scopedBuildingId() !== null && ! $editing ? $this->areaFloor : '';
        $this->reset('areaId', 'buildingId', 'areaName', 'areaFloor', 'areaRoomCode');
        $this->areaFloor = $keepFloor;
        $this->areaType = 'Laboratory';
        $this->areaStatus = 'Active';
        $this->successMessage = $editing ? 'Room updated.' : 'Room created.';

        return $area;
    }

    protected function systemCodeFor(Building $building, string $roomCode): string
    {
        return Area::systemCodeFor($building, $roomCode, $this->areaId ?? 0);
    }

    public function editArea(int $id): void
    {
        $this->authorizePlaceManagement();
        $area = $this->manageableRooms()->findOrFail($id);
        $this->areaId = $area->id;
        $this->buildingId = $area->building_id;
        $this->areaName = $area->name;
        $this->areaType = $area->area_type;
        $this->areaFloor = $area->floor ?? '';
        $this->areaRoomCode = $area->room_code ?? '';
        $this->areaStatus = $area->status;
        // The form sits beside the table; this brings it into view and puts the cursor in it.
        $this->dispatch('room-edit-started');
    }

    public function cancelAreaEdit(): void
    {
        $this->reset('areaId', 'areaName', 'areaRoomCode');
        if ($this->scopedBuildingId() === null) {
            $this->reset('buildingId', 'areaFloor');
        }
        $this->areaType = 'Laboratory';
        $this->areaStatus = 'Active';
        $this->resetValidation(['buildingId', 'areaName', 'areaType', 'areaFloor', 'areaRoomCode', 'areaStatus']);
    }

    public function deleteArea(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $area = $this->manageableRooms()->withCount(['floorPlans', 'assets', 'sensorNodes'])->findOrFail($id);
        if ($area->floor_plans_count + $area->assets_count + $area->sensor_nodes_count > 0) {
            $area->update(['status' => 'Inactive']);
            $logger->record('room.deactivated', $area, ['code' => $area->code]);
            $this->successMessage = 'Room deactivated. Linked records were retained.';

            return;
        }

        $logger->record('room.deleted', $area, ['code' => $area->code]);
        $area->delete();
        $this->successMessage = 'Empty room deleted.';
    }

    /** @return Builder<Area> */
    protected function manageableRooms(): Builder
    {
        return Area::query()->when($this->scopedBuildingId(), fn (Builder $query, int $id) => $query->where('building_id', $id));
    }
}
