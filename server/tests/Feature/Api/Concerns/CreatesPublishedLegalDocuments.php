<?php

namespace Tests\Feature\Api\Concerns;

use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;

trait CreatesPublishedLegalDocuments
{
    protected function createPublishedLegalVersion(string $slug, string $title, int $version = 1): LegalDocumentVersion
    {
        $document = LegalDocument::create([
            'slug' => $slug,
            'title' => $title,
        ]);

        return $document->versions()->create([
            'version' => $version,
            'content' => 'Test policy content for '.$title.'.',
            'published_at' => now(),
        ]);
    }
}
