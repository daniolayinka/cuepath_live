<?php

namespace Database\Seeders;

use App\AuthPresentation;
use App\LandingContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PublicContentSeeder extends Seeder
{
    public function run(): void
    {
        $description = 'Preview cues in CuePath, then present on a projector or add your private live output URL as a browser source in OBS or another compatible production tool.';
        foreach (['home' => 'CuePath · From cue to screen', 'features' => 'Features · CuePath', 'pricing' => 'Pricing · CuePath', 'blog' => 'Blog · CuePath'] as $slug => $title) {
            $data = ['title' => $title, 'meta_title' => $title, 'meta_description' => $description,
                'canonical_url' => '', 'indexable' => true, 'follow_links' => true,
                'social_title' => '', 'social_description' => '', 'social_image_id' => null, 'social_image_alt' => '',
                'hero_title' => "From cue to screen.\nStay in control.",
                'hero_description' => 'Prepare songs, slides and media. Preview every moment, then send it live—from your computer or phone.'];
            if ($slug === 'home') {
                $data['hero_title'] = LandingContent::HERO_TITLE;
                $data['hero_description'] = LandingContent::HERO_DESCRIPTION;
                $data['meta_title'] = LandingContent::HERO_TITLE.' · CuePath';
                $data['meta_description'] = LandingContent::HOME_META_DESCRIPTION;
            }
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
            ['What is included in the Free plan?', 'Bible presentation is free. Search for passages in your chosen Bible translation. Bookmark passages and preview the next verse. Present verses full screen, on either side or in the lower quarter. You can clear the live output at any time. Songs and other production tools require a paid plan.'],
            ['Which documents can I present?', 'PDF and PPTX files become presentation pages. DOCX text becomes readable landscape pages with adjustable text size. PowerPoint animations are rendered as static pages.'],
            ['How do I present on a projector or use the live output URL?', 'For a projector, open the projector view on the presentation display. CuePath provides a live output URL. Add it as a browser source in OBS or another production tool that accepts a browser source. Send Live controls what appears there. Keep the output URL private.'],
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
