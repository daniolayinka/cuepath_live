<?php

namespace Tests\Feature;

use App\DocumentPages;
use App\Events\LiveStateChanged;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DocumentPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => true, 'filesystems.disks.r2.key' => 'test', 'filesystems.disks.r2.secret' => 'test', 'filesystems.disks.r2.bucket' => 'test', 'filesystems.disks.r2.endpoint' => 'https://storage.example.test']);
        Storage::fake('r2');
        Event::fake([LiveStateChanged::class]);
    }

    private function docx(string $text = 'Hello from a landscape presentation.', ?string $xml = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cuepath-docx-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $xml ?? '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, 'message.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    public function test_docx_upload_creates_private_landscape_pages_and_larger_text_repagininates(): void
    {
        $user = User::factory()->create(['paid_until' => now()->addMonth()]);
        $file = $this->docx(str_repeat('Readable words for our event presentation. ', 100));
        try {
            $group = MediaGroup::create(['user_id' => $user->id, 'name' => 'Service notes', 'kind' => 'file']);
            $response = $this->actingAs($user)->postJson('/studio/documents', ['document' => $file, 'font_size' => 40, 'title' => 'Welcome', 'group_id' => $group->id])->assertCreated()->assertJsonPath('title', 'Welcome')->assertJsonPath('group_id', $group->id)->assertJsonPath('kind', 'docx')->assertJsonPath('metadata.format', 'landscape');
            $id = $response->json('id');
            $originalPages = $response->json('metadata.pages');
            $resized = $this->patchJson('/studio/documents/'.$id.'/size', ['font_size' => 88])->assertOk()->assertJsonPath('metadata.font_size', 88);
            $this->assertGreaterThan($originalPages, $resized->json('metadata.pages'));
            $asset = MediaAsset::findOrFail($id);
            Storage::disk('r2')->assertExists($asset->path);
            $this->postJson('/studio/media/live', ['asset_id' => $id, 'page' => 1])->assertOk()->assertJsonPath('background.kind', 'docx');
            $this->postJson('/studio/media/live', ['asset_id' => $id, 'page' => 501])->assertUnprocessable();
            $other = User::factory()->create(['paid_until' => now()->addMonth()]);
            $this->actingAs($other)->patchJson('/studio/documents/'.$id.'/size', ['font_size' => 52])->assertNotFound();
        } finally {
            @unlink($file->getRealPath());
        }
    }

    public function test_untrusted_xml_entities_cannot_be_loaded_and_no_file_is_stored(): void
    {
        $file = $this->docx(xml: '<!DOCTYPE foo [<!ENTITY external SYSTEM "file:///etc/passwd">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&external;</w:t></w:r></w:p></w:body></w:document>');
        try {
            $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth()]))->postJson('/studio/documents', ['group_id' => $this->mediaGroupId('file'), 'document' => $file])->assertUnprocessable();
            $this->assertSame(0, MediaAsset::count());
            $this->assertSame([], Storage::disk('r2')->allFiles());
        } finally {
            @unlink($file->getRealPath());
        }
    }

    public function test_free_cannot_upload_and_paid_cannot_bypass_workspace_quota_or_claim_another_group(): void
    {
        $file = $this->docx();
        try {
            $this->actingAs(User::factory()->create())->postJson('/studio/documents', ['document' => $file])->assertForbidden();
            $user = User::factory()->create(['paid_until' => now()->addMonth()]);
            config(['billing.storage_bytes' => 1]);
            $this->actingAs($user)->postJson('/studio/documents', ['group_id' => $this->mediaGroupId('file'), 'document' => $file])->assertUnprocessable();
            $this->assertSame(0, MediaAsset::count());
            config(['billing.storage_bytes' => 2000000000]);
            $group = MediaGroup::create(['user_id' => User::factory()->create()->id, 'name' => 'Private', 'kind' => 'file']);
            $this->postJson('/studio/documents', ['document' => $file, 'group_id' => $group->id])->assertUnprocessable();
        } finally {
            @unlink($file->getRealPath());
        }
    }

    public function test_unicode_pagination_preserves_text_and_fits_the_output_grid(): void
    {
        $text = str_repeat('Welcome everyone! Ẹ káàbọ̀. 欢迎大家 ', 500);
        $result = app(DocumentPages::class)->paginate($text, 64);
        $this->assertGreaterThan(1, $result['pages']);
        foreach ($result['page_texts'] as $page) {
            $this->assertLessThanOrEqual((int) floor(880 / (64 * 1.4)), count(explode("\n", $page)));
            foreach (explode("\n", $page) as $line) {
                $this->assertLessThanOrEqual((int) floor(1720 / (64 * 0.65)), mb_strwidth($line));
            }
        }
        $this->assertSame(preg_replace('/\s/u', '', $text), preg_replace('/\s/u', '', implode('', $result['page_texts'])));
    }

    public function test_pdf_upload_is_read_and_kept_in_private_storage(): void
    {
        if (! is_executable(config('documents.pdfinfo'))) {
            $this->markTestSkipped('pdfinfo is not installed.');
        }
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth()]));
        $file = new UploadedFile(base_path('tests/Fixtures/media-slides.pdf'), 'pages.pdf', 'application/pdf', null, true);
        $result = $this->postJson('/studio/documents', ['group_id' => $this->mediaGroupId('file'), 'document' => $file])->assertCreated()->assertJsonPath('kind', 'pdf');
        $this->assertGreaterThan(0, $result->json('metadata.pages'));
        Storage::disk('r2')->assertExists(MediaAsset::findOrFail($result->json('id'))->path);
    }

    public function test_real_powerpoint_conversion_produces_screen_ready_pdf_pages(): void
    {
        if (! is_executable(config('documents.libreoffice')) || ! is_executable(config('documents.pdfinfo'))) {
            $this->markTestSkipped('LibreOffice and pdfinfo are required.');
        }
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth()]));
        $file = new UploadedFile(base_path('tests/Fixtures/presentation.pptx'), 'presentation.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', null, true);
        $result = $this->postJson('/studio/documents', ['group_id' => $this->mediaGroupId('file'), 'document' => $file])->assertCreated()->assertJsonPath('kind', 'pdf')->assertJsonPath('metadata.pages', 1)->assertJsonPath('metadata.original_format', 'pptx');
        $asset = MediaAsset::findOrFail($result->json('id'));
        $this->assertStringStartsWith('%PDF-', Storage::disk('r2')->get($asset->path));
    }
}
