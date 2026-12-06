<?php

namespace Tests\Feature\Web;

use App\Models\AssetType;
use App\Models\Role;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AssetPhotoRecognitionService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/** Photo recognition through Claude, the provider the system uses by default. */
class AssetPhotoRecognitionClaudeTest extends TestCase
{
    use RefreshDatabase;

    public function test_claude_suggests_name_category_risk_and_shape_for_a_new_kind(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        $transport = $this->fakeClaude(['object' => 'Hot Plate Stirrer', 'existing_kind' => 'none', 'shape' => 'bench', 'color' => '#d9d9d9', 'category' => 'Laboratory Equipment', 'risk' => 'High', 'reason' => 'It heats liquids and can ignite solvent vapour.']);

        Livewire::test('admin.operations-management', ['page' => 'asset-types'])
            ->set('assetTypePhoto', UploadedFile::fake()->image('stirrer.jpg', 300, 300))
            ->assertHasNoErrors()
            ->assertSet('assetTypeName', 'Hot Plate Stirrer')
            ->assertSet('assetTypeCategory', 'Laboratory Equipment')
            ->assertSet('assetTypeRisk', 'High')
            ->assertSet('assetTypeShape', 'bench')
            ->assertSet('assetTypeColor', '#D9D9D9')
            ->assertSee('It heats liquids and can ignite solvent vapour.')
            ->call('saveAssetType')->assertHasNoErrors();

        $type = AssetType::query()->where('name', 'Hot Plate Stirrer')->firstOrFail();
        $this->assertSame(['Laboratory Equipment', 'High'], [$type->category, $type->default_risk_level]);

        $body = $transport->bodies[0];
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('image', $body['messages'][0]['content'][0]['type']);
        $this->assertSame('image/jpeg', $body['messages'][0]['content'][0]['source']['media_type']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertContains('none', $body['output_config']['format']['schema']['properties']['existing_kind']['enum']);
        Http::assertNothingSent();
    }

    public function test_claude_matches_a_photo_to_an_existing_kind(): void
    {
        $cylinder = AssetType::query()->create(['name' => 'Gas Cylinder', 'category' => 'Chemical', 'default_risk_level' => 'High', 'is_active' => true]);
        $transport = $this->fakeClaude(['object' => 'Oxygen Tank', 'existing_kind' => 'Gas Cylinder', 'shape' => 'cylinder', 'color' => '#3a8f5c', 'category' => 'Chemical', 'risk' => 'High', 'reason' => 'Compressed gas.']);

        $photo = UploadedFile::fake()->image('tank.png');
        $result = app(AssetPhotoRecognitionService::class)->recognize($photo->getRealPath(), 'image/png');

        $this->assertSame($cylinder->name, $result['existing']);
        $this->assertSame('claude', $result['provider']);
        $this->assertContains('Gas Cylinder', $transport->bodies[0]['output_config']['format']['schema']['properties']['existing_kind']['enum']);
    }

    public function test_answers_outside_the_allowed_lists_are_not_trusted(): void
    {
        $this->fakeClaude(['object' => 'Thing', 'existing_kind' => 'Made Up Kind', 'shape' => 'drum', 'color' => 'blue', 'category' => 'Weapons', 'risk' => 'Extreme', 'reason' => '']);

        $photo = UploadedFile::fake()->image('thing.png');
        $result = app(AssetPhotoRecognitionService::class)->recognize($photo->getRealPath(), 'image/png');

        $this->assertNull($result['existing']);
        $this->assertSame(['Chemical', 'High', '#2F6FD6'], [$result['category'], $result['risk'], $result['color']]);
    }

    public function test_a_failed_call_asks_for_a_manual_choice(): void
    {
        $transport = $this->fakeClaude([]);
        $transport->status = 500;

        $photo = UploadedFile::fake()->image('thing.png');
        $result = app(AssetPhotoRecognitionService::class)->recognize($photo->getRealPath(), 'image/png');

        $this->assertStringContainsString('could not be recognised', $result['error']);
    }

    private function fakeClaude(array $answer): object
    {
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'anthropic_api_key' => 'test-key-not-real', 'claude_model' => 'claude-opus-5-5', 'ai_provider' => 'claude', 'is_active' => true]);
        Http::fake();
        $transport = new class implements ClientInterface
        {
            public array $bodies = [];

            public array $answer = [];

            public int $status = 200;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->bodies[] = json_decode((string) $request->getBody(), true);
                if ($this->status !== 200) {
                    return new Response($this->status, ['content-type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'Overloaded']]));
                }

                return new Response(200, ['content-type' => 'application/json'], json_encode([
                    'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
                    'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'text', 'text' => json_encode($this->answer)]],
                    'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
                ]));
            }
        };
        $transport->answer = $answer;
        $this->app->instance(AssetPhotoRecognitionService::class, new AssetPhotoRecognitionService($transport));

        return $transport;
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }
}
