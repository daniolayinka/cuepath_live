<?php

namespace Tests\Feature;

use App\WordPresentation;
use App\WordSlideDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class WordSlidesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cuepath-word-test-'.Str::uuid();
        File::ensureDirectoryExists($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function package(string $body, array $files = []): string
    {
        $path = $this->directory.'/'.Str::uuid().'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"><w:body>'.$body.'</w:body></w:document>');
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return $path;
    }

    private function extract(string $path, array $limits = []): array
    {
        return app(WordSlideDocument::class)->extract($path, $this->directory.'/images', [...['max_images' => 50, 'max_image_bytes' => 5242880], ...$limits]);
    }

    public function test_extraction_preserves_style_structure_wording_emphasis_and_explicit_breaks(): void
    {
        $path = $this->package('<w:p><w:pPr><w:pStyle w:val="CustomHeading"/></w:pPr><w:r><w:t>Evidence &amp; decisions</w:t></w:r></w:p><w:p><w:r><w:rPr><w:b/><w:i/></w:rPr><w:t xml:space="preserve">Keep these words. </w:t><w:br/><w:t>Ẹ káàbọ̀. 欢迎</w:t></w:r><w:r><w:br w:type="page"/><w:t>Next page</w:t></w:r></w:p>', ['word/styles.xml' => '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:styleId="CustomHeading"><w:name w:val="A custom heading"/><w:pPr><w:outlineLvl w:val="1"/></w:pPr></w:style></w:styles>']);
        $result = $this->extract($path);
        $this->assertSame([], $result['issues']);
        $this->assertSame(2, $result['blocks'][0]['heading']);
        $this->assertSame('Evidence & decisions', $result['blocks'][0]['runs'][0]['text']);
        $this->assertSame("Keep these words. \nẸ káàbọ̀. 欢迎", implode('', array_column($result['blocks'][1]['runs'], 'text')));
        $this->assertTrue($result['blocks'][1]['runs'][0]['bold']);
        $this->assertTrue($result['blocks'][1]['runs'][0]['italic']);
        $this->assertSame('break', $result['blocks'][2]['type']);
        $this->assertSame('Next page', $result['blocks'][3]['runs'][0]['text']);
    }

    public function test_inline_images_keep_their_position_and_repeated_images_use_one_extracted_asset(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
        $picture = '<w:r><w:drawing><wp:inline><a:blip r:embed="rId1"/></wp:inline></w:drawing></w:r>';
        $path = $this->package('<w:p><w:r><w:t>Before image</w:t></w:r>'.$picture.'<w:r><w:t>After image</w:t></w:r></w:p><w:p>'.$picture.'</w:p>', ['word/_rels/document.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/photo.png"/></Relationships>', 'word/media/photo.png' => $image]);
        $result = $this->extract($path);
        $this->assertSame(['text', 'image', 'text', 'image'], array_column($result['blocks'], 'type'));
        $this->assertCount(1, $result['images']);
        $this->assertSame($result['blocks'][1]['ref'], $result['blocks'][3]['ref']);
        $this->assertSame($image, File::get(array_values($result['images'])[0]['path']));
    }

    public function test_numbering_keeps_its_identity_nesting_and_explicit_start(): void
    {
        $path = $this->package('<w:p><w:pPr><w:numPr><w:ilvl w:val="1"/><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>A nested item</w:t></w:r></w:p>', ['word/numbering.xml' => '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="1"><w:start w:val="3"/><w:numFmt w:val="lowerLetter"/><w:lvlText w:val="%2)"/></w:lvl></w:abstractNum><w:num w:numId="7"><w:abstractNumId w:val="0"/></w:num></w:numbering>']);
        $list = $this->extract($path)['blocks'][0]['list'];
        $this->assertSame(['id' => '7', 'level' => 1, 'format' => 'lowerLetter', 'start' => 3, 'pattern' => '%2)'], $list);
    }

    public function test_unsupported_content_is_reported_and_external_images_are_never_fetched(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Keep text</w:t></w:r><w:r><w:drawing><a:blip r:link="external"/></w:drawing></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>A table</w:t></w:r></w:p></w:tc></w:tr></w:tbl>');
        $result = $this->extract($path);
        $this->assertContains('Linked external images', $result['issues']);
        $this->assertContains('Tables', $result['issues']);
        $this->assertSame([], $result['images']);
    }

    public function test_zip_path_traversal_is_rejected_before_any_image_is_written(): void
    {
        $this->expectException(ValidationException::class);
        $this->extract($this->package('<w:p><w:r><w:t>Safe text</w:t></w:r></w:p>', ['../outside' => 'bad']));
    }

    public function test_document_type_and_entity_declarations_are_rejected(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Safe text</w:t></w:r></w:p>');
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('word/document.xml', '<!DOCTYPE document [<!ENTITY external SYSTEM "file:///etc/passwd">]><document>&external;</document>');
        $zip->close();
        $this->expectException(ValidationException::class);
        $this->extract($path);
    }

    public function test_compressed_archive_size_does_not_bypass_the_expanded_entry_limit(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Small document</w:t></w:r></w:p>', ['word/large.xml' => str_repeat(' ', 10000001)]);
        $this->assertLessThan(200000, filesize($path));
        $this->expectException(ValidationException::class);
        $this->extract($path);
    }

    public function test_undefined_numbering_is_reported_instead_of_becoming_an_unnoticed_bullet(): void
    {
        $result = $this->extract($this->package('<w:p><w:pPr><w:numPr><w:numId w:val="9"/></w:numPr></w:pPr><w:r><w:t>Keep this item</w:t></w:r></w:p>'));
        $this->assertContains('Unresolved list numbering', $result['issues']);
        $this->assertSame('Keep this item', $result['blocks'][0]['runs'][0]['text']);
    }

    public function test_composition_keeps_text_after_an_image_in_a_following_continuation(): void
    {
        $runs = fn (string $text): array => ['type' => 'text', 'runs' => [['text' => $text]], 'heading' => null, 'role' => null, 'list' => null];
        $deck = app(WordPresentation::class)->compose([$runs('Before image'), ['type' => 'image', 'ref' => 'picture', 'caption' => []], $runs('After image')], [], 'Example');
        $this->assertCount(2, $deck['slides']);
        $this->assertSame(['text', 'image'], array_column($deck['slides'][0]['blocks'], 'type'));
        $this->assertSame('After image', $deck['slides'][1]['blocks'][0]['runs'][0]['text']);
    }
}
