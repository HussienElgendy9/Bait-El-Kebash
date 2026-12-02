<?php

namespace Tests\Feature\Api;

use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Api\Concerns\CreatesPublishedLegalDocuments;
use Tests\TestCase;

class LegalDocumentTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    public function test_public_endpoint_returns_the_latest_published_version_only(): void
    {
        $published = $this->createPublishedLegalVersion('terms', 'Terms of Service');
        $published->legalDocument->versions()->create([
            'version' => 2,
            'content' => 'Unpublished draft content.',
        ]);

        $this->getJson('/api/legal-documents/terms')
            ->assertOk()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.content', $published->content);
    }

    public function test_public_endpoint_returns_not_found_when_no_version_is_published(): void
    {
        $document = LegalDocument::create([
            'slug' => 'privacy',
            'title' => 'Privacy Policy',
        ]);
        $document->versions()->create([
            'version' => 1,
            'content' => 'Draft only.',
        ]);

        $this->getJson('/api/legal-documents/privacy')->assertNotFound();
    }

    public function test_super_admin_can_create_and_publish_a_legal_version(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        Sanctum::actingAs($superAdmin);
        $document = LegalDocument::create([
            'slug' => 'terms',
            'title' => 'Terms of Service',
        ]);

        $draft = $this->postJson("/api/admin/legal-documents/{$document->id}/versions", [
            'content' => 'Reviewed policy content.',
        ])->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->json('data.id');

        $this->postJson("/api/admin/legal-document-versions/{$draft}/publish")
            ->assertOk()
            ->assertJsonPath('data.published_by', $superAdmin->id);

        $this->assertDatabaseHas('legal_document_versions', [
            'id' => $draft,
            'published_by' => $superAdmin->id,
        ]);
    }

    public function test_regular_admin_cannot_manage_legal_versions(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $document = LegalDocument::create([
            'slug' => 'terms',
            'title' => 'Terms of Service',
        ]);

        $this->postJson("/api/admin/legal-documents/{$document->id}/versions", [
            'content' => 'Policy content.',
        ])->assertForbidden();

        $this->assertDatabaseCount('legal_document_versions', 0);
    }
}
