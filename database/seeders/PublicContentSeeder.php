<?php

namespace Database\Seeders;

use App\AuthPresentation;
use App\LandingContent;
use App\PublicContent;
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
            ['Does editing change what the audience sees?', 'No. Prepare and check your next cue in Preview. The audience keeps seeing the current cue until you select Send Live.'],
            ['Can I control slides from my phone?', 'Yes. Sign in to the phone companion, pair it with your workspace operator and use the slide controls to move through the presentation.'],
            ['What is included in the Free plan?', 'Bible presentation is free. Search for passages in your chosen Bible translation. Bookmark passages and preview the next verse. Present verses full screen, on either side or in the lower quarter. You can clear the live output at any time.'],
            ['Which documents can I present?', 'PDF and PPTX files become presentation pages. DOCX text becomes readable landscape pages with adjustable text size. PowerPoint animations are rendered as static pages.'],
            ['Does the projector carry sound?', 'No. The projector view shows the picture only. For sound in OBS, add your private live output URL as a Browser Source. It carries enabled media audio and any main audio you explicitly send to OBS.'],
            ['Does Paid renew automatically?', 'You can renew manually. If the workspace owner selects automatic renewal at checkout, Squad charges the agreed amount each month or year. The owner can cancel future renewals in Billing.'],
        ];
        foreach ($faqs as $index => [$question, $answer]) {
            $this->insert('faq', 'faq-'.($index + 1), ['title' => $question, 'answer' => $answer, 'placements' => ['home', 'features'], 'sort_order' => ($index + 1) * 10]);
        }
        $this->insert('faq', 'faq-7', ['title' => 'Do I need Studio Live to use OBS?',
            'answer' => 'No. CuePath Studio includes a private live output URL you can add as a Browser Source in OBS. Studio Live adds incoming cameras, such as capture cards and remote feeds.',
            'placements' => ['home', 'features'], 'sort_order' => 51]);
    }

    public function registerDestinations(): void
    {
        $pages = json_decode(file_get_contents(resource_path('content/public-destinations.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (PublicContent::destinationPaths() as $slug => $path) {
            $page = $pages[ltrim($path, '/')];
            $this->insert('page', $slug, [
                'title' => $page['title'], 'hero_title' => $page['title'], 'hero_description' => $page['intro'],
                'meta_title' => $page['title'].' · CuePath', 'meta_description' => $page['intro'],
                'indexable' => true, 'follow_links' => true,
            ]);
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
