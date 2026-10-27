<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\MaintenanceTicket;
use App\Models\NotificationRecipient;
use App\Models\ScheduledReport;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AssetAppearanceService;
use App\Services\AssetPhotoRecognitionService;
use App\Services\SensorHealthService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class OperationsManagement extends Component
{
    use WithFileUploads;

    #[Url(except: 'floor-plans')]
    public string $tab = 'floor-plans';

    /** Set when one section is shown as its own page (e.g. Equipment kinds), without the Operations tabs. */
    public bool $standalone = false;

    /** Sections that have their own page, with the menu group they belong to. */
    public const STANDALONE_PAGES = [
        'asset-types' => ['title' => 'Equipment kinds', 'subtitle' => 'The kinds of equipment you keep and how each looks in 3D. Adding an item from a photo creates its kind for you.', 'group' => 'Places'],
        'maintenance' => ['title' => 'Repairs', 'subtitle' => 'Sensor inspections and repair work, from reported to done.', 'group' => 'Response'],
        'recipients' => ['title' => 'Notifications', 'subtitle' => 'Who gets Telegram alerts, and the messages that were sent.', 'item' => 'Notifications'],
        'scheduled-reports' => ['title' => 'Scheduled reports', 'subtitle' => 'Reports that are created and sent automatically.', 'item' => 'Reports'],
    ];

    public function mount(?string $page = null): void
    {
        if ($page !== null && isset(self::STANDALONE_PAGES[$page])) {
            $this->standalone = true;
            $this->tab = $page;
        }
    }

    public function updatingTab(string $value): void
    {
        abort_if($this->standalone, 403);
    }

    public ?int $floorPlanId = null;

    public string $floorPlanName = '';

    public string $floorPlanLocation = '';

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

    public string $assetTypeName = '';

    public ?int $assetTypeId = null;

    public string $assetTypeCategory = 'Laboratory Equipment';

    public string $assetTypeRisk = 'Low';

    public string $assetTypeShape = '';

    public string $assetTypeColor = '';

    public $assetTypePhoto;

    public ?string $assetTypePhotoPath = null;

    public string $assetTypeRecognition = '';

    public ?int $planAreaId = null;

    public ?int $planBuildingId = null;

    public string $planFloorLabel = '';

    public $planImage;

    public bool $planReplacementConfirmed = false;

    public ?int $ticketId = null;

    public ?int $ticketNodeId = null;

    public ?int $ticketAssigneeId = null;

    public string $ticketTitle = '';

    public string $ticketDescription = '';

    public string $ticketPriority = 'Medium';

    public string $ticketStatus = 'Open';

    public ?int $recipientId = null;

    public string $recipientName = '';

    public string $recipientChatId = '';

    public ?int $recipientUserId = null;

    public string $recipientMinimumSeverity = 'Warning';

    public bool $recipientEscalationsOnly = false;

    public bool $recipientActive = true;

    public ?int $scheduledReportId = null;

    public string $reportName = '';

    public string $reportFrequency = 'weekly';

    public string $reportFormat = 'pdf';

    public string $reportEmail = '';

    public ?int $reportNodeId = null;

    public bool $reportActive = true;

    public ?string $successMessage = null;

    public function saveBuilding(ActivityLogger $logger): void
    {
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
    }

    public function editBuilding(int $id): void
    {
        $building = Building::query()->findOrFail($id);
        $this->buildingEditId = $building->id;
        $this->buildingCode = $building->code;
        $this->buildingName = $building->name;
        $this->buildingAddress = $building->address_or_block ?? '';
        $this->buildingStatus = $building->status;
    }

    public function deactivateBuilding(int $id, ActivityLogger $logger): void
    {
        $building = Building::query()->findOrFail($id);
        $building->update(['status' => 'Inactive']);
        $logger->record('building.deactivated', $building, ['code' => $building->code]);
        $this->successMessage = 'Building deactivated. Its rooms and history were retained.';
    }

    public function saveArea(ActivityLogger $logger): void
    {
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
        $current = $this->areaId ? Area::query()->findOrFail($this->areaId) : null;
        // The system code is made from the building and room codes, so nobody has to invent a second code. It only changes when one of those changes.
        $code = $current && $current->building_id === $building->id && $current->room_code === $roomCode ? $current->code : $this->systemCodeFor($building, $roomCode);
        $attributes = ['building_id' => $building->id, 'code' => $code, 'name' => $data['areaName'], 'area_type' => $data['areaType'], 'building' => $building->name, 'floor' => trim($data['areaFloor']), 'room_code' => $roomCode, 'status' => $data['areaStatus']];
        $editing = $this->areaId !== null;
        $before = $editing ? Area::query()->findOrFail($this->areaId)->only(array_keys($attributes)) : null;
        $area = $editing ? tap(Area::query()->findOrFail($this->areaId))->update($attributes) : Area::query()->create($attributes);
        $logger->record($editing ? 'room.updated' : 'room.created', $area, ['room_id' => $area->id, 'before' => $before, 'after' => $area->only(array_keys($attributes))]);
        $this->reset('areaId', 'buildingId', 'areaName', 'areaFloor', 'areaRoomCode');
        $this->areaType = 'Laboratory';
        $this->areaStatus = 'Active';
        $this->successMessage = $editing ? 'Room updated.' : 'Room created.';
    }

    private function systemCodeFor(Building $building, string $roomCode): string
    {
        $base = trim(Str::limit((string) preg_replace('/[^A-Z0-9]+/', '-', strtoupper($building->code.'-'.$roomCode)), 46, ''), '-');
        $code = $base;
        for ($n = 2; Area::query()->where('code', $code)->whereKeyNot($this->areaId ?? 0)->exists(); $n++) {
            $code = "{$base}-{$n}";
        }

        return $code;
    }

    public function editArea(int $id): void
    {
        $area = Area::query()->findOrFail($id);
        $this->areaId = $area->id;
        $this->buildingId = $area->building_id;
        $this->areaName = $area->name;
        $this->areaType = $area->area_type;
        $this->areaFloor = $area->floor ?? '';
        $this->areaRoomCode = $area->room_code ?? '';
        $this->areaStatus = $area->status;
    }

    public function deleteArea(int $id, ActivityLogger $logger): void
    {
        $area = Area::query()->withCount(['floorPlans', 'assets', 'sensorNodes'])->findOrFail($id);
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

    public function saveAssetType(ActivityLogger $logger, AssetAppearanceService $appearances): void
    {
        $data = $this->validate([
            'assetTypeName' => ['required', 'string', 'max:255', 'unique:asset_types,name,'.($this->assetTypeId ?? 'NULL')],
            'assetTypeCategory' => ['required', 'in:Chemical,Laboratory Equipment,Electrical / IT,Safety Equipment,General'],
            'assetTypeRisk' => ['required', 'in:Low,Medium,High,Critical'],
            'assetTypeShape' => ['nullable', Rule::in(array_keys(AssetAppearanceService::SHAPES))],
            'assetTypeColor' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'assetTypePhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ]);
        $editing = $this->assetTypeId !== null;
        $attributes = ['name' => $data['assetTypeName'], 'category' => $data['assetTypeCategory'], 'default_risk_level' => $data['assetTypeRisk'], 'is_active' => true];
        $before = $editing ? AssetType::query()->findOrFail($this->assetTypeId)->only(array_keys($attributes)) : null;
        $type = $editing ? tap(AssetType::query()->findOrFail($this->assetTypeId))->update($attributes) : AssetType::query()->create($attributes);
        $photoPath = $this->assetTypePhoto ? $this->assetTypePhoto->store('asset-type-photos', 'public') : $this->assetTypePhotoPath;
        $appearances->save($type, $this->assetTypeShape ?: null, $this->assetTypeColor ?: null, $photoPath, auth()->id());
        $appearance = $appearances->forType($type);
        $logger->record($editing ? 'asset_type.updated' : 'asset_type.created', $type, ['before' => $before, 'after' => $type->only(array_keys($attributes)) + ['appearance' => ['shape' => $appearance['shape'], 'color' => $appearance['color'], 'custom' => $appearance['custom']]]]);
        $this->resetAssetTypeForm();
        $this->successMessage = $editing ? 'Asset type updated.' : 'Asset type created.';
    }

    public function editAssetType(int $id, AssetAppearanceService $appearances): void
    {
        $type = AssetType::query()->findOrFail($id);
        $this->resetAssetTypeForm();
        $this->assetTypeId = $type->id;
        $this->assetTypeName = $type->name;
        $this->assetTypeCategory = $type->category;
        $this->assetTypeRisk = $type->default_risk_level;
        $appearance = $appearances->forType($type);
        $this->assetTypeShape = $appearance['custom'] ? $appearance['shape'] : '';
        $this->assetTypeColor = $appearance['custom'] ? $appearance['color'] : '';
        $this->assetTypePhotoPath = $appearance['photoPath'];
    }

    public function cancelAssetTypeEdit(): void
    {
        $this->resetAssetTypeForm();
    }

    /** A new photo is recognised straight away so the shape and colour are filled in before the type is saved. */
    public function updatedAssetTypePhoto(): void
    {
        $this->assetTypeRecognition = '';
        $this->validateOnly('assetTypePhoto', ['assetTypePhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120']]);
        if (! $this->assetTypePhoto) {
            return;
        }
        $result = app(AssetPhotoRecognitionService::class)->recognize($this->assetTypePhoto->getRealPath(), (string) $this->assetTypePhoto->getMimeType());
        if (isset($result['error'])) {
            $this->addError('assetTypePhoto', $result['error']);

            return;
        }
        $this->assetTypeShape = $result['shape'];
        $this->assetTypeColor = $result['color'];
        $this->assetTypeRecognition = "Recognised as {$result['object']}: ".AssetAppearanceService::SHAPES[$result['shape']].'.';
    }

    public function updatedAssetTypeShape(): void
    {
        $this->assetTypeColor = AssetAppearanceService::SHAPE_COLORS[$this->assetTypeShape] ?? '';
        $this->assetTypeRecognition = '';
    }

    public function deleteAssetType(int $id, ActivityLogger $logger, AssetAppearanceService $appearances): void
    {
        $type = AssetType::query()->withCount('assets')->findOrFail($id);
        abort_if($type->assets_count > 0, 409, 'This type is assigned to assets and cannot be deleted.');
        $logger->record('asset_type.deleted', $type, ['name' => $type->name]);
        $appearances->forget($type, auth()->id());
        $type->delete();
    }

    public function uploadAreaPlan(ActivityLogger $logger): void
    {
        $data = $this->validate([
            'planBuildingId' => ['required', 'exists:buildings,id'],
            'planFloorLabel' => ['required', 'string', 'max:100'],
            'planImage' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);
        $building = Building::query()->findOrFail($data['planBuildingId']);
        $plan = $building->floorPlans()->where('floor_label', $data['planFloorLabel'])->latest()->first();
        if ($plan?->image_path && ! $this->planReplacementConfirmed) {
            throw ValidationException::withMessages(['planReplacementConfirmed' => 'Confirm that markers may need alignment after replacing this plan.']);
        }
        $before = $plan?->only(['building_id', 'name', 'floor_label', 'location', 'image_path', 'scan_source', 'status']);
        $oldImagePath = $plan?->image_path;
        $path = $this->planImage->store('floor-plans', 'public');
        $attributes = ['building_id' => $building->id, 'area_id' => null, 'name' => $building->name.' '.$data['planFloorLabel'].' Floor Plan', 'floor_label' => $data['planFloorLabel'], 'location' => $building->name, 'image_path' => $path, 'scan_source' => 'manual', 'status' => FloorPlan::STATUS_DRAFT, 'created_by' => auth()->id()];
        $plan = $plan ? tap($plan)->update($attributes) : FloorPlan::query()->create($attributes);
        if ($oldImagePath) {
            Storage::disk('public')->delete($oldImagePath);
        }
        $logger->record('floor_plan.image_uploaded', $plan, ['building_id' => $building->id, 'before' => $before, 'after' => $plan->only(array_keys($attributes))]);
        $this->reset('planBuildingId', 'planFloorLabel', 'planImage', 'planReplacementConfirmed');
        $this->successMessage = ($before['status'] ?? null) === FloorPlan::STATUS_PUBLISHED
            ? 'Floor plan replaced and moved back to Draft. Check the markers, then publish it again.'
            : 'Floor plan uploaded as a draft. Map the rooms, then publish it.';
    }

    public function setFloorPlanStatus(int $id, string $status, ActivityLogger $logger): void
    {
        abort_unless(in_array($status, [FloorPlan::STATUS_DRAFT, FloorPlan::STATUS_PUBLISHED], true), 422);
        $plan = FloorPlan::query()->withCount('zones')->findOrFail($id);
        if ($status === FloorPlan::STATUS_PUBLISHED && ! $plan->image_path) {
            throw ValidationException::withMessages(['floorPlanStatus' => 'Upload a floor plan image before publishing it.']);
        }
        if ($status === FloorPlan::STATUS_PUBLISHED && $plan->zones_count < 1) {
            throw ValidationException::withMessages(['floorPlanStatus' => 'Add at least one zone before publishing the twin.']);
        }
        $before = $plan->status;
        $plan->update(['status' => $status]);
        $logger->record('floor_plan.status_changed', $plan, ['area_id' => $plan->area_id, 'before' => ['status' => $before], 'after' => ['status' => $status]]);
        $this->successMessage = $status === FloorPlan::STATUS_PUBLISHED
            ? "{$plan->name} published. Viewers can now open its rooms."
            : "{$plan->name} moved back to Draft. Only managers can see it.";
    }

    public function saveFloorPlan(ActivityLogger $logger): void
    {
        $data = $this->validate(['floorPlanName' => ['required', 'string', 'max:255'], 'floorPlanLocation' => ['required', 'string', 'max:255']]);
        $attributes = ['name' => $data['floorPlanName'], 'location' => $data['floorPlanLocation'], 'scan_source' => 'manual'];
        $editing = $this->floorPlanId !== null;
        $plan = $editing ? tap(FloorPlan::findOrFail($this->floorPlanId))->update($attributes) : FloorPlan::create([...$attributes, 'created_by' => auth()->id()]);
        $logger->record($editing ? 'floor_plan.updated' : 'floor_plan.created', $plan);
        $this->reset('floorPlanId', 'floorPlanName', 'floorPlanLocation');
        $this->successMessage = $editing ? 'Floor plan updated.' : 'Floor plan created.';
    }

    public function editFloorPlan(int $id): void
    {
        $plan = FloorPlan::findOrFail($id);
        $this->floorPlanId = $plan->id;
        $this->floorPlanName = $plan->name;
        $this->floorPlanLocation = $plan->location;
    }

    public function deleteFloorPlan(int $id, ActivityLogger $logger): void
    {
        $plan = FloorPlan::findOrFail($id);
        $logger->record('floor_plan.deleted', $plan, ['name' => $plan->name]);
        $plan->delete();
    }

    public function saveTicket(ActivityLogger $logger): void
    {
        $data = $this->validate(['ticketNodeId' => ['required', 'exists:sensor_nodes,id'], 'ticketAssigneeId' => ['nullable', 'exists:users,id'], 'ticketTitle' => ['required', 'string', 'max:255'], 'ticketDescription' => ['nullable', 'string', 'max:5000'], 'ticketPriority' => ['required', 'in:Low,Medium,High,Critical'], 'ticketStatus' => ['required', 'in:Open,In Progress,Resolved,Cancelled']]);
        $attributes = ['sensor_node_id' => $data['ticketNodeId'], 'assigned_to' => $data['ticketAssigneeId'], 'title' => $data['ticketTitle'], 'description' => $data['ticketDescription'] ?: null, 'priority' => $data['ticketPriority'], 'status' => $data['ticketStatus'], 'resolved_at' => $data['ticketStatus'] === 'Resolved' ? now() : null];
        $editing = $this->ticketId !== null;
        $ticket = $editing ? tap(MaintenanceTicket::findOrFail($this->ticketId))->update($attributes) : MaintenanceTicket::create([...$attributes, 'reported_by' => auth()->id()]);
        $logger->record($editing ? 'maintenance_ticket.updated' : 'maintenance_ticket.created', $ticket);
        $this->resetTicket();
    }

    public function editTicket(int $id): void
    {
        $ticket = MaintenanceTicket::findOrFail($id);
        $this->ticketId = $ticket->id;
        $this->ticketNodeId = $ticket->sensor_node_id;
        $this->ticketAssigneeId = $ticket->assigned_to;
        $this->ticketTitle = $ticket->title;
        $this->ticketDescription = $ticket->description ?? '';
        $this->ticketPriority = $ticket->priority;
        $this->ticketStatus = $ticket->status;
    }

    public function deleteTicket(int $id, ActivityLogger $logger): void
    {
        $ticket = MaintenanceTicket::findOrFail($id);
        $logger->record('maintenance_ticket.deleted', $ticket, ['title' => $ticket->title]);
        $ticket->delete();
    }

    public function saveRecipient(ActivityLogger $logger): void
    {
        $data = $this->validate(['recipientName' => ['required', 'string', 'max:255'], 'recipientChatId' => ['required', 'string', 'max:100', 'unique:notification_recipients,telegram_chat_id,'.($this->recipientId ?? 'NULL')], 'recipientUserId' => ['nullable', 'integer', 'exists:users,id'], 'recipientMinimumSeverity' => ['required', 'in:Low,Warning,High,Critical'], 'recipientEscalationsOnly' => ['boolean'], 'recipientActive' => ['boolean']]);
        $attributes = ['display_name' => $data['recipientName'], 'telegram_chat_id' => $data['recipientChatId'], 'user_id' => $data['recipientUserId'], 'minimum_severity' => $data['recipientMinimumSeverity'], 'receive_escalations_only' => $data['recipientEscalationsOnly'], 'is_active' => $data['recipientActive']];
        $editing = $this->recipientId !== null;
        $recipient = $editing ? tap(NotificationRecipient::findOrFail($this->recipientId))->update($attributes) : NotificationRecipient::create($attributes);
        $logger->record($editing ? 'notification_recipient.updated' : 'notification_recipient.created', $recipient, ['minimum_severity' => $recipient->minimum_severity]);
        $this->resetRecipient();
    }

    public function editRecipient(int $id): void
    {
        $recipient = NotificationRecipient::findOrFail($id);
        $this->recipientId = $recipient->id;
        $this->recipientName = $recipient->display_name;
        $this->recipientChatId = $recipient->telegram_chat_id;
        $this->recipientUserId = $recipient->user_id;
        $this->recipientMinimumSeverity = $recipient->minimum_severity;
        $this->recipientEscalationsOnly = $recipient->receive_escalations_only;
        $this->recipientActive = $recipient->is_active;
    }

    public function deleteRecipient(int $id, ActivityLogger $logger): void
    {
        $recipient = NotificationRecipient::findOrFail($id);
        $logger->record('notification_recipient.deleted', $recipient, ['display_name' => $recipient->display_name]);
        $recipient->delete();
    }

    public function saveScheduledReport(ActivityLogger $logger): void
    {
        $data = $this->validate(['reportName' => ['required', 'string', 'max:255'], 'reportFrequency' => ['required', 'in:weekly,monthly'], 'reportFormat' => ['required', 'in:pdf,excel'], 'reportEmail' => ['required', 'email'], 'reportNodeId' => ['nullable', 'exists:sensor_nodes,id'], 'reportActive' => ['boolean']]);
        $attributes = ['name' => $data['reportName'], 'frequency' => $data['reportFrequency'], 'format' => $data['reportFormat'], 'recipient_email' => $data['reportEmail'], 'node_id' => $data['reportNodeId'], 'is_active' => $data['reportActive']];
        $editing = $this->scheduledReportId !== null;
        $report = $editing ? tap(ScheduledReport::findOrFail($this->scheduledReportId))->update($attributes) : ScheduledReport::create([...$attributes, 'created_by' => auth()->id()]);
        $logger->record($editing ? 'scheduled_report.updated' : 'scheduled_report.created', $report, ['frequency' => $report->frequency, 'format' => $report->format]);
        $this->resetReport();
    }

    public function editScheduledReport(int $id): void
    {
        $report = ScheduledReport::findOrFail($id);
        $this->scheduledReportId = $report->id;
        $this->reportName = $report->name;
        $this->reportFrequency = $report->frequency;
        $this->reportFormat = $report->format;
        $this->reportEmail = $report->recipient_email;
        $this->reportNodeId = $report->node_id;
        $this->reportActive = $report->is_active;
    }

    public function deleteScheduledReport(int $id, ActivityLogger $logger): void
    {
        $report = ScheduledReport::findOrFail($id);
        $logger->record('scheduled_report.deleted', $report, ['name' => $report->name]);
        $report->delete();
    }

    public function render(): View
    {
        $sensorHealth = app(SensorHealthService::class);
        $appearances = app(AssetAppearanceService::class);
        $assetTypes = AssetType::query()->orderBy('name')->get();
        $areas = Area::query()->with(['floorPlans' => fn ($query) => $query->latest(), 'sensorNodes'])->withCount(['assets', 'sensorNodes'])->orderBy('name')->get();
        $areas->each(fn (Area $area) => $area->sensorNodes->each(
            fn (SensorNode $node) => $node->setAttribute('computed_health_status', $sensorHealth->status($node))
        ));

        return view('livewire.admin.operations-management', [
            'standalonePages' => self::STANDALONE_PAGES,
            'buildings' => Building::query()->withCount(['rooms', 'floorPlans'])->orderBy('name')->get(),
            'areas' => $areas,
            // Most rooms are mapped on their building's floor plan, so ask the shared resolver instead of the room's own plans.
            'floorLabels' => FloorPlan::query()->whereNotNull('floor_label')->pluck('floor_label')->merge($areas->pluck('floor'))->filter()->unique()->sort()->values(),
            'twinAreaIds' => $areas->filter(fn (Area $area) => FloorPlan::resolveForArea($area) !== null)->pluck('id'),
            'assetTypes' => $assetTypes,
            'assetShapes' => AssetAppearanceService::SHAPES,
            'assetTypeAppearances' => $assetTypes->mapWithKeys(fn (AssetType $type): array => [$type->id => $appearances->forType($type)]),
            'assetTypePreview' => $this->assetTypeShape !== ''
                ? ['shape' => $this->assetTypeShape, 'color' => $this->assetTypeColor ?: AssetAppearanceService::SHAPE_COLORS[$this->assetTypeShape] ?? '#8F9AA0']
                : $appearances->defaultFor($this->assetTypeCategory),
            'floorPlans' => FloorPlan::withCount('zones')->latest()->get(),
            'buildingPlans' => FloorPlan::query()->with('building')->whereNull('area_id')->whereNotNull('building_id')
                ->withCount(['zones as mapped_rooms_count' => fn ($query) => $query->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)])
                ->orderBy('building_id')->orderBy('floor_label')->get(),
            'tickets' => MaintenanceTicket::with(['sensorNode', 'assignee'])->latest()->get(),
            'recipients' => NotificationRecipient::with('user:id,full_name')->orderBy('display_name')->get(),
            'recipientStaff' => User::query()->dutyEligible()->orderBy('full_name')->get(['id', 'full_name']),
            'scheduledReports' => ScheduledReport::with(['sensorNode', 'runs' => fn ($query) => $query->latest()->limit(1)])->latest()->get(),
            'nodes' => SensorNode::orderBy('node_code')->get(),
            'personnel' => User::where('user_status', 'Active')->orderBy('full_name')->get(),
        ]);
    }

    private function resetAssetTypeForm(): void
    {
        $this->reset('assetTypeId', 'assetTypeName', 'assetTypeShape', 'assetTypeColor', 'assetTypePhoto', 'assetTypePhotoPath', 'assetTypeRecognition');
        $this->assetTypeCategory = 'Laboratory Equipment';
        $this->assetTypeRisk = 'Low';
        $this->resetValidation(['assetTypePhoto', 'assetTypeShape', 'assetTypeColor']);
    }

    private function resetTicket(): void
    {
        $this->reset('ticketId', 'ticketNodeId', 'ticketAssigneeId', 'ticketTitle', 'ticketDescription');
        $this->ticketPriority = 'Medium';
        $this->ticketStatus = 'Open';
    }

    private function resetRecipient(): void
    {
        $this->reset('recipientId', 'recipientName', 'recipientChatId', 'recipientUserId');
        $this->recipientMinimumSeverity = 'Warning';
        $this->recipientEscalationsOnly = false;
        $this->recipientActive = true;
    }

    private function resetReport(): void
    {
        $this->reset('scheduledReportId', 'reportName', 'reportEmail', 'reportNodeId');
        $this->reportFrequency = 'weekly';
        $this->reportFormat = 'pdf';
        $this->reportActive = true;
    }
}
