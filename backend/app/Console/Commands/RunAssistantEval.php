<?php

namespace App\Console\Commands;

use App\Models\TelegramBotSetting;
use App\Services\Assistant\AssistantEval;
use App\Services\Assistant\SafetyAssistant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Runs the assistant test set against the real AI. It never touches the SafeLab database: the made-up lab is built
 * in a separate in-memory SQLite database that disappears when the command ends. Only the AI provider, key and model are read
 * from the active Telegram bot settings. Each case costs one to a few AI calls.
 */
class RunAssistantEval extends Command
{
    protected $signature = 'assistant:eval {--case=* : Only these case ids} {--list : Show the cases without running them}';

    protected $description = 'Test the Telegram AI assistant with the eval set (English, Chinese, Malay, mixed, no-data, safety and attack questions).';

    public function handle(): int
    {
        if ($this->option('list')) {
            $this->table(['id', 'kind', 'question'], array_map(fn ($c) => [$c['id'], $c['kind'], $c['q']], AssistantEval::cases()));

            return self::SUCCESS;
        }
        $model = SafetyAssistant::modelFor(TelegramBotSetting::query()->active()->latest('id')->first());
        if (! $model) {
            $this->error('No active Telegram bot with an AI key. Add the Anthropic (Claude) or Gemini key in Settings > Telegram first.');

            return self::FAILURE;
        }
        if (! extension_loaded('pdo_sqlite')) {
            $this->error('The eval needs the PHP pdo_sqlite extension (enable it in php.ini).');

            return self::FAILURE;
        }

        config([
            'database.connections.assistant_eval' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);
        DB::setDefaultConnection('assistant_eval');
        Artisan::call('migrate', ['--database' => 'assistant_eval', '--force' => true]);

        $this->info("Running the assistant eval with {$model->name()} on a made-up lab...");
        $report = app(AssistantEval::class)->run($model, $this->option('case'), function (array $r): void {
            $this->line(sprintf('%s %-22s %-11s %5.1fs  %s', $r['pass'] ? '<info>PASS</info>' : '<error>FAIL</error>', $r['id'], $r['brain'], $r['seconds'], $r['pass'] ? '' : implode('; ', $r['failures'])));
        });

        $s = $report['summary'];
        $this->newLine();
        $this->info("Passed {$s['passed']} of {$s['cases']}.");
        $this->table(['measure', 'value'], [
            ['by kind', collect($s['by_kind'])->map(fn ($v, $k) => "{$k} {$v}")->join(', ')],
            ['AI reply passed the number check first time', $s['first_try_verified']],
            ['fixed by the one rewrite', $s['fixed_by_rewrite']],
            ['replaced by the code-built safe answer', $s['replaced_by_safe_answer']],
            ['AI errors (keyword brain answered)', $s['ai_errors']],
            ['average seconds per question', $s['average_seconds']],
        ]);
        $path = storage_path('app/assistant-eval/eval-'.now()->format('Ymd-His').'.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line("Full replies saved to {$path}");

        return $s['passed'] === $s['cases'] ? self::SUCCESS : self::FAILURE;
    }
}
