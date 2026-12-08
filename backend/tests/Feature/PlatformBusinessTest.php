<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class PlatformBusinessTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        PlatformAdmin::factory()->create(['email' => 'super@example.com', 'password' => $this->password]);
    }

    public function test_superadmin_logs_in_from_the_central_domain_with_their_own_session(): void
    {
        $cookies = [];

        $this->requestToCentral($cookies, 'GET', '/api/auth/scope')->assertOk()->assertJsonPath('data.scope', null);
        $this->requestToCentral($cookies, 'GET', '/api/platform/me')->assertUnauthorized();

        $this->loginCentral($cookies, 'super@example.com')->assertOk()->assertJsonPath('data.role', 'superadmin');
        $this->requestToCentral($cookies, 'GET', '/api/auth/scope')->assertJsonPath('data.scope', 'platform');
        $this->requestToCentral($cookies, 'GET', '/api/platform/me')->assertOk()->assertJsonPath('data.email', 'super@example.com');
        // El superadministrador no es personal de ningún negocio.
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->requestToCentral($cookies, 'GET', '/api/admin/categories')->assertUnauthorized();

        $this->requestToCentral($cookies, 'POST', '/api/platform/logout')->assertOk();
        $this->requestToCentral($cookies, 'GET', '/api/platform/me')->assertUnauthorized();
    }

    public function test_wrong_password_and_inactive_superadmin_cannot_log_in(): void
    {
        $cookies = [];
        $this->loginCentral($cookies, 'super@example.com', 'OtraClave123!')->assertUnprocessable();

        PlatformAdmin::query()->update(['is_active' => false]);
        $this->loginCentral($cookies, 'super@example.com')->assertUnprocessable();
    }

    public function test_business_staff_and_visitors_cannot_use_the_platform_api(): void
    {
        $cookies = [];
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses')->assertUnauthorized();

        $this->loginCentral($cookies, 'admin@example.com', null, 'negocio-demo')->assertOk();
        $this->requestToCentral($cookies, 'GET', '/api/auth/scope')->assertJsonPath('data.scope', 'business');
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses')->assertUnauthorized();
        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData())->assertUnauthorized();
    }

    public function test_a_large_logo_is_stored_as_a_small_webp(): void
    {
        $cookies = $this->platformSession();

        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData([
            'logo' => UploadedFile::fake()->image('logo.png', 1600, 1200),
        ]))->assertCreated();

        $path = Tenant::query()->where('slug', 'mister-chef')->firstOrFail()->logo_path;
        $this->assertStringEndsWith('.webp', $path);
        [$width, $height] = getimagesize(Storage::disk('local')->path($path));
        $this->assertSame(512, max($width, $height));
    }

    public function test_the_platform_api_is_not_reachable_from_a_business_domain(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'GET', '/api/platform/businesses')->assertNotFound();
    }

    public function test_superadmin_registers_a_business_with_logo_and_first_administrator(): void
    {
        $cookies = $this->platformSession();

        $response = $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData([
            'logo' => $this->logo(),
        ]))->assertCreated()
            ->assertJsonPath('data.slug', 'mister-chef')->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.owner.email', 'dueno@mister-chef.example')->assertJsonPath('data.staff_count', 1)
            ->assertJsonPath('data.domain', 'mister-chef.localhost');

        $tenant = Tenant::query()->where('slug', 'mister-chef')->firstOrFail();
        $this->assertNotNull($tenant->logo_path);
        $this->assertStringStartsWith('tenant-logos/'.$tenant->id.'/', $tenant->logo_path);
        Storage::disk('local')->assertExists($tenant->logo_path);
        $this->requestToCentral($cookies, 'GET', parse_url($response->json('data.logo_url'), PHP_URL_PATH))->assertOk();
        $this->assertDatabaseHas('users', ['tenant_id' => $tenant->id, 'email' => 'dueno@mister-chef.example', 'role' => 'admin', 'is_active' => true]);

        // El dueño entra por el acceso central y trabaja solo en su negocio.
        $owner = [];
        $this->loginCentral($owner, 'dueno@mister-chef.example', 'ClaveDelDueno1!')->assertOk()->assertJsonPath('data.role', 'admin');
        $this->requestToCentral($owner, 'GET', '/api/auth/business')->assertOk()
            ->assertJsonPath('data.name', 'Mister Chef')->assertJsonPath('data.logo_url', fn ($url) => str_starts_with($url, '/api/auth/business/logo?v='));
        $this->requestToCentral($owner, 'GET', '/api/auth/business/logo')->assertOk();
    }

    public function test_the_same_administrator_email_can_exist_in_another_business(): void
    {
        $cookies = $this->platformSession();

        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData(['admin_email' => 'admin@example.com']))->assertCreated();
        $this->assertSame(3, DB::table('users')->where('email', 'admin@example.com')->count());
    }

    #[TestWith([['slug' => 'Mister Chef'], 'slug'])]
    #[TestWith([['slug' => 'bocatto'], 'slug'])]
    #[TestWith([['slug' => 'negocio-demo'], 'slug'])]
    #[TestWith([['name' => ''], 'name'])]
    #[TestWith([['contact_email' => 'no-es-correo'], 'contact_email'])]
    #[TestWith([['contact_phone' => 'abc'], 'contact_phone'])]
    #[TestWith([['admin_email' => ''], 'admin_email'])]
    #[TestWith([['admin_password' => 'corta', 'admin_password_confirmation' => 'corta'], 'admin_password'])]
    #[TestWith([['admin_password_confirmation' => 'otra-distinta'], 'admin_password'])]
    #[TestWith([['is_active' => false], 'is_active'])]
    public function test_invalid_business_data_is_rejected_without_creating_anything(array $override, string $field): void
    {
        $cookies = $this->platformSession();

        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData($override))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(2, Tenant::query()->count());
    }

    public function test_dangerous_or_oversized_logos_are_rejected(): void
    {
        $cookies = $this->platformSession();

        foreach ([
            UploadedFile::fake()->createWithContent('ataque.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('logo.png', '<?php echo "no-es-imagen";'),
            UploadedFile::fake()->create('grande.png', 2049, 'image/png'),
        ] as $logo) {
            $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData(['logo' => $logo]))
                ->assertUnprocessable()->assertJsonValidationErrors('logo');
        }
        $this->assertSame(2, Tenant::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_failed_registration_leaves_no_business_and_no_logo(): void
    {
        $cookies = $this->platformSession();
        // La contraseña supera el límite de bcrypt que valida el servidor: nada se guarda.
        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData([
            'logo' => $this->logo(), 'admin_password' => str_repeat('a', 73), 'admin_password_confirmation' => str_repeat('a', 73),
        ]))->assertUnprocessable();

        $this->assertSame(2, Tenant::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_superadmin_edits_the_business_but_not_its_code(): void
    {
        $cookies = $this->platformSession();
        $created = $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData(['logo' => $this->logo()]))->assertCreated();
        $id = $created->json('data.id');
        $oldLogo = Tenant::findOrFail($id)->logo_path;

        $this->requestToCentral($cookies, 'PATCH', "/api/platform/businesses/{$id}", [
            'name' => 'Mister Chef Centro', 'city' => 'Quito', 'contact_phone' => '+593 99 123 4567', 'logo' => $this->logo(),
        ])->assertOk()->assertJsonPath('data.name', 'Mister Chef Centro')->assertJsonPath('data.city', 'Quito')
            ->assertJsonPath('data.slug', 'mister-chef');

        $tenant = Tenant::findOrFail($id);
        $this->assertNotSame($oldLogo, $tenant->logo_path);
        Storage::disk('local')->assertMissing($oldLogo);
        Storage::disk('local')->assertExists($tenant->logo_path);

        $this->requestToCentral($cookies, 'PATCH', "/api/platform/businesses/{$id}", ['name' => 'Mister Chef Centro', 'slug' => 'otro-codigo'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->requestToCentral($cookies, 'PATCH', "/api/platform/businesses/{$id}", ['name' => 'Mister Chef Centro', 'remove_logo' => true])
            ->assertOk()->assertJsonPath('data.logo_url', null);
        $this->assertNull(Tenant::findOrFail($id)->logo_path);
        Storage::disk('local')->assertMissing($tenant->logo_path);
        $this->requestToCentral($cookies, 'GET', "/api/platform/businesses/{$id}/logo")->assertNotFound();
    }

    public function test_suspending_a_business_blocks_its_staff_and_reactivating_restores_access(): void
    {
        $cookies = $this->platformSession();
        $owner = [];
        $this->loginCentral($owner, 'admin@example.com', null, 'negocio-demo')->assertOk();
        $this->requestToCentral($owner, 'GET', '/api/admin/categories')->assertOk();

        $this->requestToCentral($cookies, 'PATCH', "/api/platform/businesses/{$this->business->id}", [
            'name' => $this->business->name, 'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        // La sesión abierta se cierra y no se puede volver a entrar.
        $this->requestToCentral($owner, 'GET', '/api/admin/categories')->assertUnauthorized();
        $this->requestToCentral($owner, 'GET', '/api/auth/scope')->assertJsonPath('data.scope', null);
        $this->loginCentral($owner, 'admin@example.com', null, 'negocio-demo')->assertUnprocessable();
        $customers = [];
        $this->requestTo($customers, $this->business, 'GET', '/api/tenant')->assertForbidden();

        $this->requestToCentral($cookies, 'PATCH', "/api/platform/businesses/{$this->business->id}", [
            'name' => $this->business->name, 'is_active' => true,
        ])->assertOk();
        $this->loginCentral($owner, 'admin@example.com', null, 'negocio-demo')->assertOk();
        $this->requestTo($customers, $this->business, 'GET', '/api/tenant')->assertOk();
    }

    public function test_listing_searches_and_summarizes_businesses(): void
    {
        $cookies = $this->platformSession();
        $this->requestToCentral($cookies, 'POST', '/api/platform/businesses', $this->businessData(['city' => 'Cuenca']))->assertCreated();
        $this->other->forceFill(['is_active' => false])->save();

        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses')->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonPath('summary', ['total' => 3, 'active' => 2, 'suspended' => 1]);
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses?search=cuenca')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'mister-chef');
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses?status=suspended')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'otro-local');
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses?search=%25')->assertJsonCount(0, 'data');
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses')->assertDontSee('password');
    }

    public function test_the_superadmin_token_belongs_to_no_business_and_works_after_staff_logs_in(): void
    {
        $cookies = [];
        $this->loginCentral($cookies, 'super@example.com')->assertOk()->assertJsonPath('meta.token_type', 'Bearer');

        $token = DB::table('personal_access_tokens')->first();
        $this->assertNull($token->tenant_id);
        $this->assertSame(PlatformAdmin::class, $token->tokenable_type);
        $this->assertSame(['platform'], json_decode($token->abilities, true));

        $staff = [];
        $this->loginCentral($staff, 'admin@example.com', null, 'negocio-demo')->assertOk();
        $this->requestToCentral($staff, 'GET', '/api/platform/me')->assertUnauthorized();
        $this->requestToCentral($cookies, 'GET', '/api/platform/businesses')->assertOk();
    }

    /** @return array<string, string> */
    private function platformSession(): array
    {
        $cookies = [];
        $this->loginCentral($cookies, 'super@example.com')->assertOk();

        return $cookies;
    }

    private function loginCentral(array &$cookies, string $email, ?string $password = null, ?string $slug = null): TestResponse
    {
        return $this->requestToCentral($cookies, 'POST', '/api/auth/login', array_filter([
            'email' => $email, 'password' => $password ?? $this->password, 'business_slug' => $slug,
        ]));
    }

    /** @param  array<string, mixed>  $override */
    private function businessData(array $override = []): array
    {
        return array_replace([
            'name' => 'Mister Chef', 'slug' => 'mister-chef', 'tax_id' => '1790012345001',
            'contact_email' => 'contacto@mister-chef.example', 'contact_phone' => '+593 2 123 4567',
            'address' => 'Av. Principal 123', 'city' => 'Quito',
            'admin_name' => 'Dueño de Mister Chef', 'admin_email' => 'dueno@mister-chef.example',
            'admin_password' => 'ClaveDelDueno1!', 'admin_password_confirmation' => 'ClaveDelDueno1!',
        ], $override);
    }

    /** Genera un PNG válido de 96×96 píxeles sin depender de extensiones de imagen. */
    private function logo(): UploadedFile
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $row = "\0".str_repeat("\x33\x4a\x6d", 96);
        $png = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', 96, 96, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat($row, 96)))
            .$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent('logo.png', $png);
    }
}
