<?php

namespace Tests\Feature\Web;

use App\Models\AssetType;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AssetAppearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AssetAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_types_without_a_saved_choice_use_their_category_shape(): void
    {
        $service = app(AssetAppearanceService::class);
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $general = AssetType::query()->create(['name' => 'Waste Bin', 'category' => 'General', 'default_risk_level' => 'Low']);

        $this->assertSame(['shape' => 'drum', 'color' => '#2F6FD6', 'photoPath' => null, 'custom' => false], $service->forType($chemical));
        $this->assertSame('box', $service->forType($general)['shape']);
        $this->assertSame('rack', $service->forType(null, 'Electrical / IT')['shape']);
    }

    public function test_admin_can_choose_a_shape_and_colour_for_an_asset_type(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.operations-management', ['page' => 'asset-types'])
            ->set('assetTypeName', 'Waste Bin')->set('assetTypeCategory', 'General')->set('assetTypeRisk', 'Low')
            ->set('assetTypeShape', 'bin')
            ->assertSet('assetTypeColor', '#5B6168')
            ->set('assetTypeColor', '#3a7d44')
            ->call('saveAssetType')->assertHasNoErrors()
            ->assertSee('3D: Round bin / container');

        $type = AssetType::query()->where('name', 'Waste Bin')->firstOrFail();
        $this->assertSame(['shape' => 'bin', 'color' => '#3A7D44', 'photo_path' => null], SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY)[(string) $type->id]);

        Livewire::test('admin.operations-management')
            ->call('editAssetType', $type->id)
            ->assertSet('assetTypeShape', 'bin')
            ->assertSet('assetTypeColor', '#3A7D44')
            ->set('assetTypeShape', '')
            ->call('saveAssetType')->assertHasNoErrors();

        $this->assertArrayNotHasKey((string) $type->id, SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY));
    }

    public function test_uploaded_photo_is_recognised_into_a_preset_shape_and_kept_with_the_type(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'gemini_api_key' => 'gemini-secret-key', 'gemini_model' => 'gemini-test', 'is_active' => true]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['object' => 'Rubbish bin', 'shape' => 'bin', 'color' => '#2e7d32'])]]]]],
        ])]);

        Livewire::test('admin.operations-management', ['page' => 'asset-types'])
            ->set('assetTypeName', 'Waste Bin')->set('assetTypeCategory', 'General')
            ->set('assetTypePhoto', UploadedFile::fake()->image('bin.jpg', 300, 300))
            ->assertHasNoErrors()
            ->assertSet('assetTypeShape', 'bin')
            ->assertSet('assetTypeColor', '#2E7D32')
            ->assertSee('Recognised as Rubbish bin: General, Low risk, shown as round bin / container.')
            ->call('saveAssetType')->assertHasNoErrors();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'models/gemini-test:generateContent')
            && data_get($request->data(), 'contents.0.parts.0.inline_data.mime_type') === 'image/jpeg');
        $type = AssetType::query()->where('name', 'Waste Bin')->firstOrFail();
        $saved = SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY)[(string) $type->id];
        $this->assertSame('bin', $saved['shape']);
        Storage::disk('public')->assertExists($saved['photo_path']);

        Livewire::test('admin.operations-management')->call('deleteAssetType', $type->id);
        Storage::disk('public')->assertMissing($saved['photo_path']);
        $this->assertArrayNotHasKey((string) $type->id, SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY));
    }

    public function test_photo_recognition_without_gemini_asks_for_a_manual_choice(): void
    {
        Storage::fake('public');
        Http::fake();
        $this->actingAs($this->administrator());

        Livewire::test('admin.operations-management')
            ->set('assetTypePhoto', UploadedFile::fake()->image('bin.jpg'))
            ->assertHasErrors('assetTypePhoto')
            ->assertSet('assetTypeShape', '');

        Http::assertNothingSent();
    }

    public function test_unrecognised_shape_from_gemini_is_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'gemini_api_key' => 'gemini-secret-key', 'is_active' => true]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['object' => 'Robot', 'shape' => 'robot', 'color' => '#ffffff'])]]]]],
        ])]);

        Livewire::test('admin.operations-management')
            ->set('assetTypePhoto', UploadedFile::fake()->image('robot.png'))
            ->assertHasErrors('assetTypePhoto')
            ->assertSet('assetTypeShape', '');
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }
}
