<?php

namespace Tests\Feature\Api;

use App\Models\HeroSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HeroSectionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/hero';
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

    public function test_default_hero_is_returned_to_anyone(): void
    {
        $this->getJson('/api/site-content')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'hero' => [
                        'badge_text', 'title', 'subtitle', 'cta_label',
                        'cta_href', 'image_url', 'show_starting_price', 'is_active',
                    ],
                ],
            ])
            ->assertJsonPath('data.hero.badge_text', null)
            ->assertJsonPath('data.hero.image_url', null)
            ->assertJsonPath('data.hero.show_starting_price', true)
            ->assertJsonPath('data.hero.is_active', true);
    }

    /* ---------- permissions ---------- */

    public function test_guest_cannot_update_hero(): void
    {
        $this->update(['title' => 'New'])->assertUnauthorized();
    }

    public function test_regular_user_cannot_update_hero(): void
    {
        $this->actAs('customer');

        $this->update(['title' => 'New'])->assertForbidden();
    }

    public function test_regular_admin_cannot_update_hero(): void
    {
        $this->actAs('admin');

        $this->update(['title' => 'New'])->assertForbidden();
    }

    /* ---------- updating ---------- */

    public function test_super_admin_can_update_hero(): void
    {
        $this->actAs('super_admin');

        $this->update([
            'badge_text' => 'Order before Eid',
            'title' => "Line one\nLine two",
            'subtitle' => 'Sub',
            'cta_label' => 'Choose',
            'cta_href' => '/products',
        ])
            ->assertOk()
            ->assertJsonPath('data.badge_text', 'Order before Eid')
            ->assertJsonPath('data.cta_href', '/products');

        $this->assertDatabaseHas('hero_sections', [
            'badge_text' => 'Order before Eid',
            'cta_label' => 'Choose',
        ]);
    }

    public function test_partial_update_keeps_other_fields(): void
    {
        $this->actAs('super_admin');
        $before = HeroSection::current()->subtitle;

        $this->update(['title' => 'Only the title'])->assertOk();

        $this->assertDatabaseHas('hero_sections', [
            'title' => 'Only the title',
            'subtitle' => $before,
        ]);
    }

    public function test_empty_request_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update([])
            ->assertStatus(422)
            ->assertJson(['message' => 'At least one field must be provided for update.']);
    }

    /* ---------- validation ---------- */

    public function test_title_and_button_label_cannot_be_blank(): void
    {
        $this->actAs('super_admin');

        $this->update(['title' => '', 'cta_label' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'cta_label']);
    }

    #[DataProvider('validLinks')]
    public function test_valid_cta_links_are_accepted(string $link): void
    {
        $this->actAs('super_admin');

        $this->update(['cta_href' => $link])->assertOk();
    }

    public static function validLinks(): array
    {
        return [
            'anchor' => ['#popular'],
            'internal path' => ['/products'],
            'https url' => ['https://example.com/page'],
        ];
    }

    #[DataProvider('unsafeLinks')]
    public function test_unsafe_cta_links_are_rejected(string $link): void
    {
        $this->actAs('super_admin');

        $this->update(['cta_href' => $link])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cta_href');
    }

    public static function unsafeLinks(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data uri' => ['data:text/html;base64,AAAA'],
            'no prefix' => ['example.com'],
            // Fails until the regex is changed to '/^(#|\/(?!\/)|https?:\/\/)/'
            'protocol-relative' => ['//evil.com'],
        ];
    }

    public function test_booleans_accept_1_and_0(): void
    {
        $this->actAs('super_admin');

        $this->update(['is_active' => '0', 'show_starting_price' => '0'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.show_starting_price', false);

        $this->update(['is_active' => '1'])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_boolean_string_true_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update(['is_active' => 'true'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_active');
    }

    public function test_image_must_be_an_image(): void
    {
        $this->actAs('super_admin');

        $this->update(['image' => UploadedFile::fake()->create('hero.pdf', 100, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }

    public function test_image_over_2mb_is_rejected(): void
    {
        $this->actAs('super_admin');

        $this->update(['image' => UploadedFile::fake()->create('hero.jpg', 3000, 'image/jpeg')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }

    /* ---------- image upload ---------- */

    public function test_hero_image_upload_is_stored_and_returned(): void
    {
        $this->actAs('super_admin');

        $response = $this->update(['image' => UploadedFile::fake()->create('hero.jpg', 100, 'image/jpeg')])
            ->assertOk();

        $path = HeroSection::current()->image;

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString($path, $response->json('data.image_url'));
    }

    public function test_replacing_image_deletes_the_old_file(): void
    {
        $this->actAs('super_admin');

        $this->update(['image' => UploadedFile::fake()->create('one.jpg', 100, 'image/jpeg')])->assertOk();
        $old = HeroSection::current()->image;

        $this->update(['image' => UploadedFile::fake()->create('two.jpg', 100, 'image/jpeg')])->assertOk();
        $new = HeroSection::current()->fresh()->image;

        $this->assertNotEquals($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
    }

    public function test_updating_text_does_not_remove_existing_image(): void
    {
        $this->actAs('super_admin');

        $this->update(['image' => UploadedFile::fake()->create('hero.jpg', 100, 'image/jpeg')])->assertOk();
        $path = HeroSection::current()->image;

        $this->update(['title' => 'New title'])->assertOk();

        $this->assertEquals($path, HeroSection::current()->fresh()->image);
        Storage::disk('public')->assertExists($path);
    }

    /* ---------- cache ---------- */

    public function test_public_endpoint_shows_new_hero_after_update(): void
    {
        $this->actAs('super_admin');

        // fills the cache
        $this->getJson('/api/site-content');

        $this->update(['title' => 'Fresh title'])->assertOk();

        $this->getJson('/api/site-content')
            ->assertJsonPath('data.hero.title', 'Fresh title');
    }
}
