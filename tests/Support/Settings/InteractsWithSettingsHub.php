<?php

declare(strict_types=1);

namespace Tests\Support\Settings;

use App\Http\Controllers\Admin\AdminSettingsController;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingType;
use App\Support\SizeUnit;
use App\View\Composers\GlobalDataComposer;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;
use ReflectionClass;

/**
 * The schema and the request helpers every settings-hub test needs.
 *
 * These were copied into each hub test to begin with and promptly drifted -- one copy of the
 * `root_categories` table lost its timestamps, and the copies seeded different root sets, so a
 * test could pass or fail on which file it lived in. One definition here is what stops that.
 */
trait InteractsWithSettingsHub
{
    /**
     * Create the two tables the hub writes to, seeded to the state the assertions expect.
     *
     * `generate_previews` defaults on for every root, matching the column default; the XXX
     * root arrives with its adaptive budget and clips already enabled, so a test can prove an
     * unchecked box turns something off rather than only that a checked one turns it on.
     */
    protected function createSettingsHubSchema(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table): void {
                $table->string('name')->primary();
                $table->text('value')->nullable();
            });
        }

        Schema::dropIfExists('root_categories');

        Schema::create('root_categories', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->string('title');
            $table->integer('status')->default(1);
            $table->boolean('discard_executables')->default(false);
            $table->boolean('generate_previews')->default(true);
            $table->boolean('dynamic_preview_budget')->default(false);
            $table->boolean('generate_clips')->default(false);
            $table->timestamps();
        });

        DB::table('root_categories')->insert([
            ['id' => 1, 'title' => 'Other', 'discard_executables' => 0, 'dynamic_preview_budget' => 0, 'generate_clips' => 0],
            ['id' => 1000, 'title' => 'Console', 'discard_executables' => 0, 'dynamic_preview_budget' => 0, 'generate_clips' => 0],
            ['id' => 2000, 'title' => 'Movies', 'discard_executables' => 1, 'dynamic_preview_budget' => 0, 'generate_clips' => 0],
            ['id' => 4000, 'title' => 'PC', 'discard_executables' => 0, 'dynamic_preview_budget' => 0, 'generate_clips' => 0],
            ['id' => 5000, 'title' => 'TV', 'discard_executables' => 1, 'dynamic_preview_budget' => 0, 'generate_clips' => 0],
            ['id' => 6000, 'title' => 'XXX', 'discard_executables' => 1, 'dynamic_preview_budget' => 1, 'generate_clips' => 1],
        ]);
    }

    /**
     * Boot a hub test on the seeded production defaults: a fresh app key, the hub schema,
     * every SettingsTableSeeder row plus the layout title, and no cached settings or
     * composer data left over from an earlier test.
     */
    protected function bootSeededSettingsHub(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        Cache::flush();

        $this->createSettingsHubSchema();
        (new SettingsTableSeeder)->run();
        DB::table('settings')->upsert([['name' => 'title', 'value' => 'NNTmux Test']], ['name'], ['value']);
        Cache::flush();

        $this->resetGlobalComposerState();
    }

    /**
     * @param  array<string, string>  $query
     */
    protected function showSection(string $section, array $query = []): View
    {
        $request = Request::create('/admin/settings/'.$section, 'GET', $query);
        // ShareErrorsFromSession shares $errors on every web request; this direct call skips it.
        view()->share('errors', new ViewErrorBag);

        $view = app(AdminSettingsController::class)->show($request, $section);

        $this->assertInstanceOf(View::class, $view);

        return $view;
    }

    /**
     * @param  array<string, string>  $query
     */
    protected function renderSection(string $section, array $query = []): string
    {
        return $this->showSection($section, $query)->render();
    }

    /**
     * The payload the rendered card would post if the admin changed nothing.
     *
     * A card save carries every field the card owns, so a test that wants to vary one value has
     * to supply the rest. Building them from what is stored keeps such a test about the one
     * field it is interested in.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function currentCardPayload(string $section, string $card, array $overrides = []): array
    {
        $settingCard = app(SettingsRegistry::class)->card($section, $card);

        $this->assertNotNull($settingCard, 'Unknown card ['.$section.'/'.$card.'].');

        $payload = [];

        foreach ($settingCard->settings as $definition) {
            $stored = DB::table('settings')->where('name', $definition->key)->value('value');

            // match without a default: a new SettingType must be taught how it posts rather
            // than silently falling through to a string cast.
            match ($definition->type) {
                SettingType::Size => $this->addSizePayload($payload, $definition->key, $stored),
                SettingType::CheckboxSet => $payload[$definition->key] = array_values(array_filter(
                    array_map('trim', explode(',', (string) $stored)),
                    static fn (string $token): bool => $token !== '',
                )),
                // Absence means off, so the current state has to be restated or the save would
                // silently clear every root the test never mentioned.
                SettingType::RootToggles => $payload[$definition->key] = DB::table('root_categories')
                    ->where($definition->key, true)
                    ->pluck('id')
                    ->mapWithKeys(static fn ($id): array => [(string) $id => '1'])
                    ->all(),
                SettingType::Bool,
                SettingType::Int,
                SettingType::Date,
                SettingType::Enum,
                SettingType::Text,
                SettingType::Textarea, SettingType::RichText => $payload[$definition->key] = (string) $stored,
            };
        }

        return array_replace($payload, $overrides);
    }

    /**
     * A size field posts a value and a unit, so it contributes two form fields.
     *
     * @param  array<string, mixed>  $payload
     */
    private function addSizePayload(array &$payload, string $key, mixed $stored): void
    {
        $size = SizeUnit::fromBytes(is_numeric($stored) ? $stored : 0);

        $payload[$key] = (string) $size['value'];
        $payload[$key.'_unit'] = $size['unit'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function saveCard(string $section, string $card, array $payload): RedirectResponse
    {
        $request = Request::create('/admin/settings/'.$section.'/'.$card, 'POST', $payload);

        return app(AdminSettingsController::class)->update($request, $section, $card);
    }

    protected function storedSettingValue(string $name): ?string
    {
        $value = DB::table('settings')->where('name', $name)->value('value');

        return $value === null ? null : (string) $value;
    }

    /**
     * The composer memoizes into a static, which survives between tests in one process.
     */
    protected function resetGlobalComposerState(): void
    {
        (new ReflectionClass(GlobalDataComposer::class))->getProperty('resolvedData')->setValue(null, null);
    }
}
