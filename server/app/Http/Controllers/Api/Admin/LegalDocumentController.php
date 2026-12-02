<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use Illuminate\Http\Request;

class LegalDocumentController extends Controller
{
    public function index()
    {
        $documents = LegalDocument::query()
            ->with(['versions' => function ($query) {
                $query->select('id', 'legal_document_id', 'version', 'published_at')
                    ->orderByDesc('version');
            }])
            ->orderBy('slug')
            ->get();

        return response()->json(['data' => $documents]);
    }

    public function show(LegalDocument $legalDocument)
    {
        $legalDocument->load(['versions' => function ($query) {
            $query->with('publishedBy:id,name')
                ->orderByDesc('version');
        }]);

        return response()->json(['data' => $legalDocument]);
    }

    public function storeVersion(Request $request, LegalDocument $legalDocument)
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:50000'],
        ]);

        $nextVersion = ($legalDocument->versions()->max('version') ?? 0) + 1;

        $version = $legalDocument->versions()->create([
            'version' => $nextVersion,
            'content' => $validated['content'],
        ]);

        return response()->json(['data' => $version], 201);
    }

    public function updateVersion(Request $request, LegalDocumentVersion $version)
    {
        if ($version->published_at) {
            return response()->json([
                'message' => 'Published versions cannot be edited.',
            ], 422);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:50000'],
        ]);

        $version->update(['content' => $validated['content']]);

        return response()->json(['data' => $version->fresh()]);
    }

    public function publishVersion(Request $request, LegalDocumentVersion $version)
    {
        if ($version->published_at) {
            return response()->json([
                'message' => 'This version is already published.',
            ], 422);
        }

        $latestPublished = $version->legalDocument()
            ->firstOrFail()
            ->versions()
            ->whereNotNull('published_at')
            ->max('version');

        if ($latestPublished !== null && $version->version < $latestPublished) {
            return response()->json([
                'message' => 'An older version cannot replace a newer published version.',
            ], 422);
        }

        $version->update([
            'published_at' => now(),
            'published_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $version->fresh()]);
    }
}