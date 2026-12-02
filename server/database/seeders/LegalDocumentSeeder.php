<?php

namespace Database\Seeders;

use App\Models\LegalDocument;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LegalDocumentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $documents = [
            ['slug' => 'terms', 'title' => 'Terms of Service'],
            ['slug' => 'cancellation-refunds', 'title' => 'Cancellation & Refund Policy'],
            ['slug' => 'privacy', 'title' => 'Privacy Policy'],
        ];

        foreach ($documents as $document) {
            LegalDocument::firstOrCreate(
                ['slug' => $document['slug']],
                ['title' => $document['title']],
            );
        }
    }
}
