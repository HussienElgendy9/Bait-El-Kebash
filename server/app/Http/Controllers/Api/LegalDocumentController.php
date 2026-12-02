<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;

class LegalDocumentController extends Controller
{
    public function show(string $slug)
    {
        $document = LegalDocument::where('slug', $slug)->firstOrFail();

        $version = $document->versions()
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->firstOrFail();

        return response()->json([
            'data' => [
                'slug' => $document->slug,
                'title' => $document->title,
                'version' => $version->version,
                'content' => $version->content,
                'published_at' => $version->published_at,
            ],
        ]);
    }
}