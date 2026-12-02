<?php

namespace Tests\Feature\Api;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SiteSettingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/site-settings';
    private const HEADERS = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    // ADJUST: change 'role' / values if your users table works differently.
    private function actAs(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function update(array $data)
    {
        return $this->post(self::URL, $data, self::HEADERS);
    }

    /* ---------- public endpoint ---------- */

    public function test_anyone_can_read_site_content(): void
    {
        $this->getJson('/api/site-content')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'settings' => [
                        'brand_name', 'logo_url', 'footer_tagline', 'phone',
                        'address', 'hours_days', 'hours_time',
                        'whatsapp_number', 'whatsapp_url',
                        'instapay_destination', 'instapay_recipient_name',
                        'vodafone_cash_number', 'vodafone_cash_recipient_name',
                        'payment_instructions',
                    ],
                    'hero',
                ],
            ])
            ->assertJsonPath('data.settings.logo_url', null)
            ->assertJsonPath('data.settings.whatsapp_url', null)
            ->assertJsonPath('data.settings.instapay_destination', null)
            ->assertJsonPath('data.settings.vodafone_cash_number', null);
    }

    /* ---------- permissions ---------- */

    public function test_guest_cannot_update(): void
    {
        $this->update(['phone' => '0100'])->assertUnauthorized();
    }

    public function test_regular_user_cannot_update(): void
    {
        $this->actAs('customer');

        $this->update(['phone' => '0100'])->assertForbidden();
    }

    public function test_regular_admin_cannot_update(): void
    {
        $this->actAs('admin');

        $this->update(['phone' => '0100'])->assertForbidden();
    }

    /* ---------- updating ---------- */

    public function test_super_admin_can_update_fields(): void
    {
        $this->actAs('super_admin');

        $this->update([
            'brand_name' => 'بيت الكباش',
            'phone' => '01001234567',
            'address' => 'Cairo',
            'hours_days' => 'Sat - Thu',
            'hours_time' => '9am - 9pm',
            'footer_tagline' => 'Tagline',
            'whatsapp_number' => '201001234567',
            'instapay_destination' => 'bait@instapay',
            'instapay_recipient_name' => 'Bait El Kebash',
            'vodafone_cash_number' => '01001234567',
            'vodafone_cash_recipient_name' => 'Bait El Kebash Wallet',
            'payment_instructions' => 'Enter your order ID as the transfer note.',
        ])
            ->assertOk()
            ->assertJsonPath('data.phone', '01001234567')
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/201001234567')
            ->assertJsonPath('data.instapay_destination', 'bait@instapay')
            ->assertJsonPath('data.instapay_recipient_name', 'Bait El Kebash')
            ->assertJsonPath('data.vodafone_cash_number', '01001234567')
            ->assertJsonPath('data.vodafone_cash_recipient_name', 'Bait El Kebash Wallet')
            ->assertJsonPath('data.payment_instructions', 'Enter your order ID as the transfer note.');

        $this->assertDatabaseHas('site_settings', [
            'phone' => '01001234567',
            'address' => 'Cairo',
            'whatsapp_number' => '201001234567',
            'instapay_destination' => 'bait@instapay',
            'vodafone_cash_number' => '01001234567',
            'payment_instructions' => 'Enter your order ID as the transfer note.',
        ]);
    }

    public function test_partial_update_keeps_other_fields(): void
    {
        $this->actAs('super_admin');
        SiteSetting::current()->update(['phone' => '0100', 'address' => 'Old address']);

        $this->update(['phone' => '0111'])->assertOk();

        $this->assertDatabaseHas('site_settings', [
            'phone' => '0111',
            'address' => 'Old address',
        ]);
    }

    public function test_optional_field_can_be_cleared(): void
    {
        $this->actAs('super_admin');
        SiteSetting::current()->update(['address' => 'Cairo']);

        // Laravel turns "" into null before validation
        $this->update(['address' => ''])->assertOk();

        $this->assertDatabaseHas('site_settings', ['address' => null]);
    }

    public function test_empty_request_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update([])
            ->assertStatus(422)
            ->assertJson(['message' => 'At least one field must be provided for update.']);
    }

    /* ---------- validation ---------- */

    public function test_whatsapp_number_must_be_digits_only(): void
    {
        $this->actAs('super_admin');

        $this->update(['whatsapp_number' => '+20 100 123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('whatsapp_number');
    }

    public function test_brand_name_cannot_be_blank(): void
    {
        $this->actAs('super_admin');

        $this->update(['brand_name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('brand_name');
    }

    public function test_logo_must_be_an_image(): void
    {
        $this->actAs('super_admin');

        $this->update(['logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('logo');
    }

    public function test_svg_logo_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update(['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('logo');
    }

    public function test_logo_over_1mb_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update(['logo' => UploadedFile::fake()->create('logo.png', 1500, 'image/png')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('logo');
    }

    /* ---------- logo upload ---------- */

    public function test_logo_upload_is_stored_and_returned(): void
    {
        $this->actAs('super_admin');

        $response = $this->update(['logo' => UploadedFile::fake()->create('logo.png', 100, 'image/png')])
            ->assertOk();

        $path = SiteSetting::current()->logo;

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString($path, $response->json('data.logo_url'));
    }

    public function test_replacing_logo_deletes_the_old_file(): void
    {
        $this->actAs('super_admin');

        $this->update(['logo' => UploadedFile::fake()->create('one.png', 100, 'image/png')])->assertOk();
        $old = SiteSetting::current()->logo;

        $this->update(['logo' => UploadedFile::fake()->create('two.png', 100, 'image/png')])->assertOk();
        $new = SiteSetting::current()->fresh()->logo;

        $this->assertNotEquals($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
    }

    /* ---------- cache ---------- */

    public function test_public_endpoint_shows_new_data_after_update(): void
    {
        $this->actAs('super_admin');

        // fills the cache
        $this->getJson('/api/site-content')->assertJsonPath('data.settings.phone', null);

        $this->update(['phone' => '01001234567'])->assertOk();

        // cache was cleared, so the new value appears
        $this->getJson('/api/site-content')
            ->assertJsonPath('data.settings.phone', '01001234567');
    }
}
