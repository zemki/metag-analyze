<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Pages\Translations;
use App\Helpers\InterfaceTranslations;
use App\Role;
use App\User;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin pages check access on every Livewire request (button clicks,
 * uploads), not only when the page first loads.
 */
class AdminLivewireAccessTest extends TestCase
{
    public static function customPages(): array
    {
        return [
            'settings' => [Settings::class],
            'translations' => [Translations::class],
        ];
    }

    public function test_the_panel_login_check_runs_on_livewire_requests(): void
    {
        $this->assertContains(Authenticate::class, Livewire::getPersistentMiddleware());
    }

    #[DataProvider('customPages')]
    public function test_a_researcher_cannot_use_a_custom_admin_page(string $page): void
    {
        Livewire::actingAs($this->user)->test($page)->assertForbidden();
    }

    public function test_the_settings_page_escapes_its_translated_warning(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'settings-escape-'.uniqid();
        File::makeDirectory($dir, 0755, true);
        File::put($dir.'/de.json', json_encode(['Database Required' => '<i>Datenbank</i>']));
        config(['app.translations_path' => $dir]);
        InterfaceTranslations::registerWithTranslator();

        $role = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Admin']);
        $admin = User::factory()->create(['locale' => 'de']);
        $admin->roles()->sync([$role->id]);

        $response = $this->actingAs($admin)->get('/admin/settings');
        File::deleteDirectory($dir);

        $response->assertSee('&lt;i&gt;Datenbank&lt;/i&gt;', false);
    }
}
