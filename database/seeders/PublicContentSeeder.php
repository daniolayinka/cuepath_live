<?php

namespace Database\Seeders;

use App\AuthPresentation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PublicContentSeeder extends Seeder
{
    public function run(): void
    {
        $description = 'Prepare songs, documents, media and announcements. Preview every cue, then send it live to your projector or OBS—from your computer or phone.';
        foreach (['home' => 'CuePath · From cue to screen', 'features' => 'Features · CuePath', 'pricing' => 'Pricing · CuePath', 'blog' => 'Blog · CuePath'] as $slug => $title) {
            $data = ['title' => $title, 'meta_title' => $title, 'meta_description' => $description,
                'canonical_url' => '', 'indexable' => true, 'follow_links' => true,
                'social_title' => '', 'social_description' => '', 'social_image_id' => null, 'social_image_alt' => '',
                'hero_title' => "From cue to screen.\nStay in control.",
                'hero_description' => 'Prepare songs, slides and media. Preview every moment, then send it live—from your computer or phone.'];
            if ($slug === 'blog') {
                $data['hero_title'] = 'From preparation to presentation.';
                $data['hero_description'] = 'Ideas, guides and updates for your next event.';
            }
            $this->insert('page', $slug, $data);
        }
        $this->insert('page', AuthPresentation::SLUG, ['title' => 'Authentication screens',
            'indexable' => false, 'follow_links' => false, 'auth_images' => []]);
        $faqs = [
            ['Does editing a slide change what the audience sees?', 'Preparation and live output are separate. Check your next cue in Preview and explicitly send it to Live when you are ready.'],
            ['Can I control CuePath from my phone?', 'Yes. Sign in to the browser companion to open content, upload a file, navigate pages and send announcements. You can also pair with a workspace operator.'],
            ['What is included in the Free plan?', 'You can add, edit and present Songs for free. Paid unlocks the remaining studio features, including AO public-domain Bible editions when Bible access is enabled. NIV, NKJV and NLT are not included.'],
            ['Which documents can I present?', 'PDF and PPTX files become presentation pages. DOCX text becomes readable landscape pages with adjustable text size. PowerPoint animations are rendered as static pages.'],
            ['How do projector and OBS outputs work?', 'Open your projector output on the presentation display, or add your private output link as an OBS browser source. Your studio controls what appears there.'],
            ['Does Paid renew automatically?', 'No. You purchase a month or a year of access and renew manually. CuePath does not automatically debit your card.'],
        ];
        foreach ($faqs as $index => [$question, $answer]) {
            $this->insert('faq', 'faq-'.($index + 1), ['title' => $question, 'answer' => $answer, 'placements' => ['home', 'features'], 'sort_order' => ($index + 1) * 10]);
        }
    }

    /** @param array<string, mixed> $data */
    private function insert(string $kind, string $slug, array $data): void
    {
        if (DB::table('content_entries')->where('kind', $kind)->where('slug', $slug)->exists()) {
            return;
        }
        $data['slug'] = $slug;
        $snapshot = json_encode($data, JSON_THROW_ON_ERROR);
        $id = DB::table('content_entries')->insertGetId([
            'kind' => $kind, 'slug' => $slug, 'published_slug' => $slug, 'draft' => $snapshot, 'published' => $snapshot,
            'status' => 'published', 'version' => 1, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('content_revisions')->insert(['entry_id' => $id, 'actor_id' => null, 'action' => 'import', 'version' => 1, 'snapshot' => $snapshot, 'created_at' => now()]);
    }
}
